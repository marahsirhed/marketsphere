import React, { createContext, useContext, useEffect, useRef, useState } from "react";
import { EMPTY_CART } from "../utils/constants.js";
import { cartService } from "../services/cartService.js";
import { useAuth } from "./AuthContext.jsx";

const CartContext = createContext(null);

export function CartProvider({ children }) {
  const { user } = useAuth();
  const [cart, setCart] = useState(EMPTY_CART);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const scope = user?.role === "customer"
    ? [user.id, user.store_id, user.tenant_id].join(":") : null;
  const currentScope = useRef(scope);
  currentScope.current = scope;
  const revision = useRef(0);

  // Never let an old account's HTTP response populate a new account's cart.
  const runSnapshot = async (operation) => {
    if (!scope) throw new Error("Sign in as a shopper first.");
    const request = ++revision.current;
    try {
      const result = await operation();
      if (currentScope.current === scope && request === revision.current) {
        setCart(result);
        setError(null);
      }
      return result;
    } catch (err) {
      if (currentScope.current === scope && request === revision.current &&
          (err.status === 0 || err.status >= 500)) setError(err);
      throw err;
    }
  };

  useEffect(() => {
    let ignore = false;
    const request = ++revision.current;
    setCart(EMPTY_CART);
    setError(null);
    if (!scope) {
      setLoading(false);
      return () => {};
    }
    setLoading(true);
    cartService.get()
      .then((result) => {
        if (!ignore && request === revision.current && currentScope.current === scope) setCart(result);
      })
      .catch((err) => {
        if (!ignore && request === revision.current && currentScope.current === scope) setError(err);
      })
      .finally(() => {
        if (!ignore && currentScope.current === scope) setLoading(false);
      });
    return () => { ignore = true; };
  }, [scope]);

  const addItem = (productId, quantity = 1) =>
    runSnapshot(() => cartService.addItem(productId, quantity));

  const updateItem = (itemId, quantity) => runSnapshot(() =>
    quantity === 0 ? cartService.removeItem(itemId) : cartService.updateItem(itemId, quantity));

  const clear = () => runSnapshot(() => cartService.clear());

  const reload = () => runSnapshot(() => cartService.get());

  return (
    <CartContext.Provider
      value={{ cart, setCart, loading, error, addItem, updateItem, clear, reload }}
    >
      {children}
    </CartContext.Provider>
  );
}

export function useCart() {
  const context = useContext(CartContext);
  if (!context) throw new Error("useCart must be used inside CartProvider.");
  return context;
}
