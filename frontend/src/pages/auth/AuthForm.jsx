import React, { useState } from "react";
import { Store } from "lucide-react";
import { ErrorBox, Button, Field } from "../../components/common/ui.jsx";
import { DEMO_MODE } from "../../services/api.js";
import { useAuth } from "../../contexts/AuthContext.jsx";

export function AuthForm({ onSuccess, stores = [], selected = null }) {
  const { login, register: createAccount } = useAuth();
  const [register, setRegister] = useState(false),
    [form, setForm] = useState({
      name: "",
      first_name: "",
      last_name: "",
      store_slug: selected?.slug || "",
      role: "shopper",
      store_name: "",
      new_store_slug: "",
      currency: "JOD",
      country_code: "PS",
      email: "",
      password: "",
      password_confirmation: "",
    }),
    [busy, setBusy] = useState(false),
    [error, setError] = useState(null);
  const field = (name, value) => setForm((f) => ({ ...f, [name]: value }));
  const quickSignIn = async (id) => {
    const credentials = {
      email: `${id}@marketsphere.test`,
      password: "DemoPass123!",
    };
    setRegister(false);
    setForm((f) => ({ ...f, ...credentials }));
    setError(null);
    setBusy(true);
    try {
      const user = await login(credentials);
      await onSuccess(user);
    } catch (error) {
      setError(error);
    } finally {
      setBusy(false);
    }
  };
  const submit = async (e) => {
    e.preventDefault();
    setError(null);
    setBusy(true);
    try {
      const user = register
        ? await createAccount(form)
        : await login(DEMO_MODE ? form : {
            email: form.email,
            password: form.password,
            role: form.role,
            ...(form.role === "merchant" ? { store_slug: form.store_slug } : {}),
          });
      await onSuccess(user);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <form className="modal-body" onSubmit={submit}>
      <div className="segmented">
        <button
          type="button"
          className={!register ? "active" : ""}
          onClick={() => {
            setRegister(false);
            setError(null);
          }}
        >
          Sign in
        </button>
        <button
          type="button"
          className={register ? "active" : ""}
          onClick={() => {
            setRegister(true);
            if (form.role === "admin") field("role", "shopper");
            setError(null);
          }}
        >
          Create account
        </button>
      </div>
      <ErrorBox error={error} />
      {!DEMO_MODE && (
        <>
          <Field label="Account type">
            <select value={form.role} onChange={(e) => field("role", e.target.value)}>
              <option value="shopper">Shopper</option>
              <option value="merchant">Merchant</option>
              {!register && <option value="admin">Administrator</option>}
            </select>
          </Field>
          {((register && form.role === "shopper") || (!register && form.role === "merchant")) && (
            <Field label={register ? "Shopping store" : "Store"}>
              <input required list="auth-stores" value={form.store_slug}
                onChange={(e) => field("store_slug", e.target.value)}
                placeholder="Existing store slug" />
              <datalist id="auth-stores">
                {stores.map((s) => <option key={s.id} value={s.slug}>{s.name}</option>)}
              </datalist>
            </Field>
          )}
          {register && form.role === "shopper" && <>
            <Field label="First name" required maxLength={60} value={form.first_name}
              onChange={(e) => field("first_name", e.target.value)} />
            <Field label="Last name" required maxLength={60} value={form.last_name}
              onChange={(e) => field("last_name", e.target.value)} />
          </>}
          {register && form.role === "merchant" && <>
            <Field label="New store name" required maxLength={120} value={form.store_name}
              onChange={(e) => field("store_name", e.target.value)} />
            <Field label="New store slug" required maxLength={120} value={form.new_store_slug}
              onChange={(e) => field("new_store_slug", e.target.value)}
              pattern="[a-z0-9]+(?:-[a-z0-9]+)*" placeholder="my-new-store" />
            <Field label="Currency (three letters)" required maxLength={3}
              pattern="[A-Za-z]{3}" value={form.currency}
              onChange={(e) => field("currency", e.target.value.toUpperCase())} />
          </>}
          {register && <Field label="Country code (two letters)" required maxLength={2}
            pattern="[A-Za-z]{2}" value={form.country_code}
            onChange={(e) => field("country_code", e.target.value.toUpperCase())} />}
        </>
      )}
      {register && DEMO_MODE && (
        <Field
          label="Your name"
          value={form.name}
          onChange={(e) => field("name", e.target.value)}
          autoComplete="name"
          required
          placeholder="Alex Morgan"
        />
      )}
      <Field
        label="Email address"
        type="email"
        value={form.email}
        onChange={(e) => field("email", e.target.value)}
        autoComplete="email"
        required
        placeholder="you@example.com"
      />
      <Field
        label="Password"
        type="password"
        value={form.password}
        onChange={(e) => field("password", e.target.value)}
        autoComplete={register ? "new-password" : "current-password"}
        required
        minLength={register ? 8 : undefined}
        placeholder="At least 8 characters"
      />
      {register && (
        <Field
          label="Confirm password"
          type="password"
          value={form.password_confirmation}
          onChange={(e) => field("password_confirmation", e.target.value)}
          autoComplete="new-password"
          required
          minLength={8}
        />
      )}
      <Button type="submit" className="btn-dark full-width" busy={busy}>
        {register ? "Create your account" : "Welcome back"}
      </Button>
      {DEMO_MODE && (
        <div className="demo-login">
          <span className="eyebrow">EXPLORE A DEMO ACCOUNT</span>
          <div>
            {[
              ["Customer", "customer"],
              ["Store owner", "merchant"],
              ["Admin", "admin"],
            ].map(([label, id]) => (
              <button
                type="button"
                key={id}
                disabled={busy}
                onClick={() => quickSignIn(id)}
              >
                {label}
              </button>
            ))}
          </div>
          <p>
            Test accounts only · Password <code>DemoPass123!</code>
          </p>
        </div>
      )}
    </form>
  );
}
