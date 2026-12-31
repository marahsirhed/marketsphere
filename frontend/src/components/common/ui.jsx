import React, { useEffect, useId, useRef } from "react";
import {
  X,
  ChevronRight,
  Package,
  ShieldCheck,
  AlertCircle,
  LoaderCircle,
  ChevronLeft,
} from "lucide-react";
import { statusText } from "../../utils/constants.js";

export function Loading({ label = "Loading your space…" }) {
  return (
    <div className="loading" role="status" aria-live="polite">
      <LoaderCircle className="spin" size={25} aria-hidden="true" />
      <span>{label}</span>
    </div>
  );
}
export function Skeleton({ className = "", count = 1 }) {
  return (
    <div
      className={`skeleton-group ${className}`}
      aria-label="Loading content"
      role="status"
    >
      {Array.from({ length: count }, (_, index) => (
        <span className="skeleton" key={index} aria-hidden="true" />
      ))}
    </div>
  );
}
export function Empty({ icon: Icon = Package, title, children, action }) {
  return (
    <div className="empty-state">
      <div className="empty-icon">
        <Icon size={30} />
      </div>
      <h3>{title}</h3>
      <p>{children}</p>
      {action}
    </div>
  );
}
export function ErrorBox({ error, onRetry, title = "We could not complete that" }) {
  return error ? (
    <div className="error-box" role="alert">
      <AlertCircle size={19} />
      <div>
        <strong>{title}</strong>
        <span>{error.message || String(error)}</span>
        {error.errors && (
          <ul>
            {Object.values(error.errors)
              .flat()
              .map((m, i) => (
                <li key={i}>{m}</li>
              ))}
          </ul>
        )}
      </div>
      {onRetry && (
        <button className="text-button" onClick={onRetry}>
          Try again
        </button>
      )}
    </div>
  ) : null;
}
export function Button({ children, busy = false, className = "", ...props }) {
  return (
    <button
      className={`btn ${className}`}
      {...props}
      disabled={busy || props.disabled}
      aria-busy={busy || undefined}
    >
      {busy && <LoaderCircle className="spin" size={17} />} {children}
    </button>
  );
}
export function Field({ label, children, hint, ...props }) {
  const generatedId = useId();
  const id = props.id || generatedId;
  const describedBy =
    [
      hint ? `${id}-hint` : null,
      props.error ? `${id}-error` : null,
      props["aria-describedby"],
    ]
      .filter(Boolean)
      .join(" ") || undefined;
  const {
    "aria-describedby": _ariaDescribedBy,
    error: _error,
    id: _id,
    ...inputProps
  } = props;
  return (
    <label className={`field${props.error ? " field-error" : ""}`} htmlFor={id}>
      <span>{label}</span>
      {children ||
        (React.isValidElement(children) ? children : (
          <input
            {...inputProps}
            id={id}
            aria-label={label}
            aria-describedby={describedBy}
            aria-invalid={props.error ? true : undefined}
          />
        ))}
      {hint && (
        <small id={`${id}-hint`}>
          {hint}
        </small>
      )}
      {props.error && (
        <small id={`${id}-error`} className="field-error-text" role="alert">
          {props.error}
        </small>
      )}
    </label>
  );
}
export function Badge({ status }) {
  return (
    <span className={`status status-${status}`}>
      {statusText[status] || status}
    </span>
  );
}
export function Modal({
  title,
  subtitle,
  onClose,
  children,
  wide = false,
  drawer = false,
}) {
  const ref = useRef(null);
  const titleId = useId();
  const descriptionId = useId();
  useEffect(() => {
    const before = document.activeElement;
    document.body.style.overflow = "hidden";
    const el = ref.current;
    setTimeout(
      () => el?.querySelector("input, select, textarea, button")?.focus(),
      30,
    );
    const handler = (e) => {
      if (e.key === "Escape") onClose();
      if (e.key === "Tab") {
        const focus = [
          ...el.querySelectorAll(
            'button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex="0"]',
          ),
        ].filter((x) => x.offsetParent !== null);
        if (!focus.length) return;
        if (e.shiftKey && document.activeElement === focus[0]) {
          e.preventDefault();
          focus.at(-1).focus();
        } else if (!e.shiftKey && document.activeElement === focus.at(-1)) {
          e.preventDefault();
          focus[0].focus();
        }
      }
    };
    document.addEventListener("keydown", handler);
    return () => {
      document.body.style.overflow = "";
      document.removeEventListener("keydown", handler);
      before?.focus?.();
    };
  }, [onClose]);
  return (
    <div
      className={`modal-overlay ${drawer ? "drawer-overlay" : ""}`}
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <section
        className={`modal ${wide ? "modal-wide" : ""} ${drawer ? "drawer" : ""}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={subtitle ? descriptionId : undefined}
        ref={ref}
      >
        <header className="modal-head">
          <div>
            <h2 id={titleId}>{title}</h2>
            {subtitle && <p id={descriptionId}>{subtitle}</p>}
          </div>
          <button
            className="icon-btn"
            aria-label="Close dialog"
            onClick={onClose}
          >
            <X />
          </button>
        </header>
        {children}
      </section>
    </div>
  );
}
export function Pagination({ meta, page, setPage }) {
  if (!meta || meta.last_page <= 1) return null;
  return (
    <nav className="pagination" aria-label="Pagination">
      <span>
        Page {page} of {meta.last_page} · {meta.total} total
      </span>
      <div>
        <button
          className="icon-btn"
          aria-label="Previous page"
          aria-disabled={page <= 1}
          disabled={page <= 1}
          onClick={() => setPage(page - 1)}
        >
          <ChevronLeft size={19} />
        </button>
        <button
          className="icon-btn"
          aria-label="Next page"
          aria-disabled={page >= meta.last_page}
          disabled={page >= meta.last_page}
          onClick={() => setPage(page + 1)}
        >
          <ChevronRight size={19} />
        </button>
      </div>
    </nav>
  );
}
export function AccessGate({ user, role, onSignIn, children }) {
  if (user?.role !== role)
    return (
      <main className="container page">
        <Empty
          icon={ShieldCheck}
          title={
            user
              ? "This space belongs to a different role"
              : "Sign in to your workspace"
          }
          action={
            !user ? (
              <Button className="btn-dark" onClick={onSignIn}>
                Sign in
              </Button>
            ) : null
          }
        >
          Use a {role === "merchant" ? "store owner" : "platform administrator"}{" "}
          account to access this workspace. Each role has its own permissions.
        </Empty>
      </main>
    );
  return children;
}
export function StatCard({ label, value, icon: Icon, note }) {
  return (
    <div className="stat-card">
      <div>
        <span>{label}</span>
        <Icon size={19} />
      </div>
      <strong>{value}</strong>
      <small>{note}</small>
    </div>
  );
}
