# MarketSphere — Entity Relationship Diagram

Logical database model with selected attributes and
actual foreign-key relationships.

```mermaid
erDiagram
    TENANTS ||..o{ STORES : owns
    STORES ||..o{ CUSTOMERS : serves
    STORES ||..o{ PRODUCTS : contains
    STORES ||..o{ ORDERS : receives
    STORES ||..o{ APP_ACCOUNTS : authorizes
    CUSTOMERS ||..o{ ORDERS : places
    CUSTOMERS o|..o| APP_ACCOUNTS : account
    ORDERS ||..o{ ORDER_ITEMS : includes
    PRODUCTS ||..o{ ORDER_ITEMS : references
    ORDERS ||..o{ PAYMENTS : has

    TENANTS {
        int id PK
        varchar name
        enum plan
        char country_code
    }

    STORES {
        int id PK
        int tenant_id FK
        varchar name
        varchar slug UK
        char currency
    }

    CUSTOMERS {
        bigint id PK
        int tenant_id
        int store_id FK
        varchar email
        varchar first_name
        varchar last_name
    }

    APP_ACCOUNTS {
        bigint id PK
        int store_id FK
        bigint customer_id FK,UK
        varchar email
        varchar password_hash
        enum role
        datetime created_at
    }

    PRODUCTS {
        bigint id PK
        int tenant_id
        int store_id FK
        varchar sku
        varchar title
        decimal price
        int stock_qty
        boolean is_active
    }

    ORDERS {
        bigint id PK
        int tenant_id
        int store_id FK
        bigint customer_id FK
        varchar order_number
        enum status
        char currency
        decimal total
        datetime created_at
    }

    ORDER_ITEMS {
        bigint id PK
        int tenant_id
        bigint order_id FK
        bigint product_id FK
        int quantity
        decimal unit_price
        decimal line_total
    }

    PAYMENTS {
        bigint id PK
        int tenant_id
        bigint order_id FK
        enum provider
        enum status
        decimal amount
        char currency
    }

    EVENTS {
        bigint id
        int tenant_id
        int store_id
        bigint customer_id
        bigint product_id
        bigint order_id
        char session_id
        enum event_type
        datetime occurred_at
        json properties
    }
```

## Design notes

- All stores share the same database.
- Backend authorization restricts access by store and tenant.
- Customer email and product SKU have store-scoped unique constraints.
- App accounts use a unique store, email and role combination.
- Shopper accounts reference a customer; merchant accounts do not.
- Events contain logical references to other entities but have
  no physical foreign-key constraints.
- The Events primary key is (id) in the original schema.
  P01 proposes (id, occurred_at) with monthly RANGE partitioning.
- Redis stores shopping carts and authentication sessions outside MySQL.
- The diagram does not show every column or index.
  Refer to the SQL DDL for physical schema definitions.
