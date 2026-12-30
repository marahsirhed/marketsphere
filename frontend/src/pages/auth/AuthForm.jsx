import React, { useState } from "react";
import { Store } from "lucide-react";
import { ErrorBox, Button, Field } from "../../components/common/ui.jsx";
import { DEMO_MODE } from "../../services/api.js";
import { useAuth } from "../../contexts/AuthContext.jsx";

export function AuthForm({ onSuccess }) {
  const { login, register: createAccount } = useAuth();
  const [register, setRegister] = useState(false),
    [form, setForm] = useState({
      name: "",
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
        : await login(form);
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
            setError(null);
          }}
        >
          Create account
        </button>
      </div>
      <ErrorBox error={error} />
      {register && (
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
