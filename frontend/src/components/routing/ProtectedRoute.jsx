import React from "react";
import { Empty, Button } from "../common/ui.jsx";
import { useAuth } from "../../contexts/AuthContext.jsx";

export function ProtectedRoute({
  allowedRoles,
  onSignIn,
  children,
  title = "Sign in to continue",
}) {
  const { user, loading } = useAuth();
  if (loading) return null;
  if (!user) {
    return (
      <main className="container page">
        <Empty
          title={title}
          action={
            onSignIn ? (
              <Button className="btn-dark" onClick={onSignIn}>
                Sign in or create an account
              </Button>
            ) : null
          }
        >
          Your session is required for this area.
        </Empty>
      </main>
    );
  }
  if (!allowedRoles.includes(user.role)) {
    return (
      <main className="container page">
        <Empty title="This space belongs to a different role">
          Frontend navigation is not a security boundary. The server must also
          authorize this action.
        </Empty>
      </main>
    );
  }
  return children;
}
