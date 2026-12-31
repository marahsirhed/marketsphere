import React, { useState } from "react";
import { UserRound, Check, LogOut, LayoutDashboard } from "lucide-react";
import { Empty, ErrorBox, Button, Field } from "../../components/common/ui.jsx";
import { DEMO_MODE } from "../../services/api.js";
import { authService } from "../../services/authService.js";

export function ProfilePage({ user, setUser, onSignIn, onLogout, notify, go }) {
  if (!user)
    return (
      <main className="container page">
        <Empty
          icon={UserRound}
          title="Make yourself at home"
          action={
            <Button className="btn-dark" onClick={onSignIn}>
              Sign in or create an account
            </Button>
          }
        >
          Keep your details and good finds together.
        </Empty>
      </main>
    );
  return (
    <ProfileForm
      key={user.id}
      user={user}
      setUser={setUser}
      onLogout={onLogout}
      notify={notify}
      go={go}
    />
  );
}
function ProfileForm({ user, setUser, onLogout, notify, go }) {
  const [form, setForm] = useState({
      name: user.name,
      email: user.email,
      password: "",
      password_confirmation: "",
    }),
    [busy, setBusy] = useState(false),
    [fieldErrors, setFieldErrors] = useState({}),
    [error, setError] = useState(null);
  const save = async (e) => {
    e.preventDefault();
    const nextErrors = {};
    if (!form.name.trim()) nextErrors.name = "Enter your name.";
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim()))
      nextErrors.email = "Enter a valid email address.";
    if (form.password && form.password.length < 8)
      nextErrors.password = "Use at least 8 characters.";
    if (form.password !== form.password_confirmation)
      nextErrors.password_confirmation = "The passwords do not match.";
    setFieldErrors(nextErrors);
    if (Object.keys(nextErrors).length) return;
    setBusy(true);
    setError(null);
    try {
      const data = await authService.updateProfile(form);
      setUser(data.user);
      setForm((f) => ({ ...f, password: "", password_confirmation: "" }));
      notify("Your details are up to date.");
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <main className="container page profile-page">
      <div className="page-heading">
        <span className="eyebrow">YOUR CORNER</span>
        <h1>
          Nice to see you, {user.name.split(" ")[0]}
          <span>.</span>
        </h1>
        <p>Your account, just the way you like it.</p>
      </div>
      <div className="profile-layout">
        <aside className="account-card">
          <div className="avatar">
            {user.name
              .split(" ")
              .map((n) => n[0])
              .slice(0, 2)
              .join("")}
          </div>
          <h3>{user.name}</h3>
          <span className="role-label">{user.role}</span>
          <p>{user.email}</p>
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
            <LayoutDashboard size={17} />
            {user.role === "customer" ? "Your orders" : "Your dashboard"}
          </button>
          <button className="muted" onClick={onLogout}>
            <LogOut size={17} /> Sign out
          </button>
        </aside>
        {!DEMO_MODE ? <section className="panel profile-form">
          <h2>Account details</h2>
          <p>{user.email}</p>
          <p>Role: {user.role === "customer" ? "shopper" : user.role}</p>
          <p>Store ID: {user.store_id}</p>
        </section> : <form className="panel profile-form" onSubmit={save}>
          <h2>Personal details</h2>
          <p>Update your name, email or password.</p>
          <ErrorBox error={error} />
          {[
            ["name", "Your name", "text"],
            ["email", "Email address", "email"],
            ["password", "New password", "password"],
            ["password_confirmation", "Confirm new password", "password"],
          ].map(([key, label, type]) => (
            <Field
              key={key}
              label={label}
              type={type}
              value={form[key]}
              error={fieldErrors[key]}
              onChange={(e) =>
                setForm((f) => ({ ...f, [key]: e.target.value }))
              }
              required={key === "name" || key === "email"}
              minLength={type === "password" ? 8 : undefined}
              autoComplete={type === "password" ? "new-password" : key}
              hint={
                key === "password"
                  ? "Leave blank to keep your current password."
                  : undefined
              }
            />
          ))}
          <Button type="submit" className="btn-dark" busy={busy}>
            Save changes <Check size={17} />
          </Button>
        </form>}
      </div>
    </main>
  );
}
