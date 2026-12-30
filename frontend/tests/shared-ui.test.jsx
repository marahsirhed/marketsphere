import React, { useState } from "react";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import {
  Button,
  Field,
  Loading,
  Modal,
  Pagination,
  Skeleton,
} from "../src/components/common/ui.jsx";
import { CheckoutForm } from "../src/components/marketplace/Cart.jsx";
import { ProductForm } from "../src/pages/merchant/MerchantPage.jsx";
import { NewStoreForm } from "../src/pages/admin/AdminPage.jsx";

afterEach(cleanup);

describe("shared UI primitives", () => {
  it("renders loading and skeleton status regions", () => {
    render(
      <>
        <Loading label="Loading products" />
        <Skeleton count={2} />
      </>,
    );
    expect(screen.getAllByRole("status")[0].textContent).toContain("Loading products");
    expect(screen.getAllByRole("status")).toHaveLength(2);
  });

  it("associates a field label, hint and error", () => {
    render(
      <Field
        label="Email address"
        hint="Use the address for sign in"
        error="Enter a valid email"
        type="email"
      />,
    );
    const input = screen.getByRole("textbox", { name: "Email address" });
    expect(input.getAttribute("aria-invalid")).toBe("true");
    expect(input.getAttribute("aria-describedby")).toContain("-hint");
  });

  it("blocks checkout submission when delivery fields are invalid", () => {
    const submit = vi.fn();
    render(
      <CheckoutForm
        user={{ name: "Test Customer" }}
        cart={{ store: { name: "Test Store" }, items: [], subtotal: "0", total: "0" }}
        submit={submit}
      />,
    );
    fireEvent.change(screen.getByRole("textbox", { name: "Full name" }), {
      target: { value: "Test Customer" },
    });
    fireEvent.change(screen.getByRole("textbox", { name: "Phone number" }), {
      target: { value: "bad" },
    });
    fireEvent.change(screen.getByRole("textbox", { name: "City" }), {
      target: { value: "Ramallah" },
    });
    fireEvent.change(
      screen.getByRole("textbox", { name: "Street address & apartment" }),
      { target: { value: "12 Test Street" } },
    );
    fireEvent.click(screen.getByRole("button", { name: /place order/i }));
    expect(screen.getByRole("alert").textContent).toContain("valid phone");
    expect(submit).not.toHaveBeenCalled();
  });

  it("blocks merchant product submission with invalid name, SKU and stock", () => {
    const onSuccess = vi.fn();
    render(<ProductForm categories={[]} onSuccess={onSuccess} />);
    fireEvent.change(screen.getByRole("spinbutton", { name: "Price (ILS)" }), {
      target: { value: "-1" },
    });
    fireEvent.change(screen.getByRole("spinbutton", { name: "Stock quantity" }), {
      target: { value: "-1" },
    });
    fireEvent.submit(
      screen
        .getByRole("button", { name: /add to your collection/i })
        .closest("form"),
    );
    expect(screen.getByText("Enter a product name.")).toBeTruthy();
    expect(screen.getByText("Enter a SKU.")).toBeTruthy();
    expect(onSuccess).not.toHaveBeenCalled();
  });

  it("blocks invalid administrator store creation", () => {
    const onSuccess = vi.fn();
    render(<NewStoreForm onSuccess={onSuccess} />);
    fireEvent.submit(
      screen
        .getByRole("button", { name: /create store & merchant/i })
        .closest("form"),
    );
    expect(screen.getByText("Enter a store name.")).toBeTruthy();
    expect(onSuccess).not.toHaveBeenCalled();
  });

  it("marks a busy button and pagination boundaries accessibly", () => {
    render(
      <>
        <Button busy>Saving</Button>
        <Pagination meta={{ last_page: 3, total: 30 }} page={1} setPage={() => {}} />
      </>,
    );
    expect(screen.getByRole("button", { name: "Saving" }).getAttribute("aria-busy")).toBe("true");
    expect(screen.getByRole("button", { name: "Previous page" }).disabled).toBe(true);
  });

  it("labels dialogs and closes with Escape", () => {
    function Example() {
      const [open, setOpen] = useState(true);
      return open ? (
        <Modal title="Confirm changes" subtitle="This is an important choice" onClose={() => setOpen(false)}>
          <p>Dialog content</p>
        </Modal>
      ) : null;
    }
    render(<Example />);
    expect(screen.getByRole("dialog", { name: "Confirm changes" })).toBeTruthy();
    fireEvent.keyDown(document, { key: "Escape" });
    expect(screen.queryByRole("dialog")).toBeNull();
  });
});
