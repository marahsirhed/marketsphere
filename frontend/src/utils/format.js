export const money = (value, currency = "ILS") =>
  new Intl.NumberFormat("en-IL", {
    style: "currency",
    currency,
    maximumFractionDigits: Number(value) % 1 ? 2 : 0,
  }).format(Number(value || 0));
export const day = (value) =>
  new Intl.DateTimeFormat("en-GB", {
    day: "numeric",
    month: "short",
    year: "numeric",
  }).format(new Date(value));
