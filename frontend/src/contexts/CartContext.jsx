import React, { createContext, useContext, useEffect, useState } from "react";
import { EMPTY_CART } from "../utils/constants.js";
import { cartService } from "../services/cartService.js";
import { useAuth } from "./AuthContext.jsx";

const CartContext = createContext(null);

export function CartProvider({ children }) {
  const { user } = useAuth();
  const [cart, setCart] = useState(EMPTY_CART);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    let ignore = false;
    if (user?.role !== "customer") {
      setCart(EMPTY_CART);
      return () => {};
    }
    setLoading(true);
    cartService
      .get()
      .then((result) => {
        if (!ignore) setCart(result);
      })
      .catch(() => {
        if (!ignore) setCart(EMPTY_CART);
      })
      .finally(() => {
        if (!ignore) setLoading(false);
      });
    return () => {
      ignore = true;
    };
  }, [user?.id, user?.role]);

  const addItem = async (productId, quantity = 1) => {
    const result = await cartService.addItem(productId, quantity);
    setCart(result);
    return result;
  };
  const updateItem = async (itemId, quantity) => {
    if (quantity === 0) {
      const result = await cartService.removeItem(itemId);
      setCart(result);
      return result;
    }
    const result = await cartService.updateItem(itemId, quantity);
    setCart(result);
    return result;
  };
  const clear = async () => {
    const result = await cartService.clear();
    setCart(result);
    return result;
  };
  const reload = async () => {
    if (user?.role !== "customer") {
      setCart(EMPTY_CART);
      return EMPTY_CART;
    }
    const result = await cartService.get();
    setCart(result);
    return result;
  };

  return (
    <CartContext.Provider
      value={{ cart, setCart, loading, addItem, updateItem, clear, reload }}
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
