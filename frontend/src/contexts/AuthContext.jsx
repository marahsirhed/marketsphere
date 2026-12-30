import React, { createContext, useContext, useEffect, useRef, useState } from "react";
import { authService } from "../services/authService.js";
import { onUnauthorized } from "../services/api.js";

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const generation = useRef(0);

  useEffect(() => {
    let ignore = false;
    generation.current += 1;
    authService
      .session()
      .then((session) => {
        if (!ignore) setUser(session.user || null);
      })
      .catch(() => {
        if (!ignore) setUser(null);
      })
      .finally(() => {
        if (!ignore) setLoading(false);
      });
    return () => {
      ignore = true;
    };
  }, []);

  useEffect(() => {
    if (typeof onUnauthorized !== "function") return undefined;
    return onUnauthorized(() => {
      generation.current += 1;
      setUser(null);
    });
  }, []);

  const login = async (credentials) => {
    const result = await authService.login(credentials);
    const verified = await authService.me();
    if (!verified.user || verified.user.id !== result.user?.id) {
      throw new Error(
        "Your session could not be confirmed. Please try signing in again.",
      );
    }
    generation.current += 1;
    setUser(verified.user);
    return verified.user;
  };

  const register = async (payload) => {
    const result = await authService.register(payload);
    const verified = await authService.me();
    if (!verified.user || verified.user.id !== result.user?.id) {
      throw new Error(
        "Your session could not be confirmed. Please try signing in again.",
      );
    }
    generation.current += 1;
    setUser(verified.user);
    return verified.user;
  };

  const logout = async () => {
    try {
      await authService.logout();
    } finally {
      generation.current += 1;
      setUser(null);
    }
  };

  const refresh = async () => {
    const result = await authService.me();
    setUser(result.user || null);
    return result.user || null;
  };

  const updateProfile = async (payload) => {
    const result = await authService.updateProfile(payload);
    setUser(result.user);
    return result.user;
  };

  return (
    <AuthContext.Provider
      value={{
        user,
        setUser,
        loading,
        login,
        register,
        logout,
        refresh,
        updateProfile,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error("useAuth must be used inside AuthProvider.");
  return context;
}
