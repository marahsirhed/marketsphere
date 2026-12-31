# Checkpoint 5 — Kibana dashboards

## Dashboards

- Product Catalog Analytics: http://localhost:5601/app/dashboards#/view/marketsphere-product-catalog-analytics
- Multi-Tenant Analytics: http://localhost:5601/app/dashboards#/view/marketsphere-multi-tenant-analytics

Both use the `MarketSphere Products` data view (`marketsphere-full-products`) with no default time field. The multi-tenant dashboard has interactive `tenant_id` and `store_id` Options list controls.

## Export and import

The verified Kibana saved-object export is [marketsphere-dashboards.ndjson](../../../elasticsearch/kibana/marketsphere-dashboards.ndjson). It contains two dashboard roots and the required 16 visualization and one data-view dependencies.

To import into Kibana 8.17.0:

1. Open **Stack Management → Saved Objects → Import**.
2. Select `elasticsearch/kibana/marketsphere-dashboards.ndjson`.
3. Keep overwrite disabled unless intentionally replacing saved objects with the same IDs.
4. Confirm the import summary reports the two dashboards, 16 visualizations, and data view.
5. Open either dashboard URL above.

The export is produced by Kibana's `POST /api/saved_objects/_export` API with `includeReferencesDeep=true`. A successful export reported 19 objects and no missing references.

## Reproducible verification

Run from the repository root with the configured PHP 8.3 CLI:

```powershell
& C:\php83\php.exe evidence\elasticsearch\05_kibana_dashboards\create_data_view.php
& C:\php83\php.exe evidence\elasticsearch\05_kibana_dashboards\provision_dashboards.php
& C:\php83\php.exe evidence\elasticsearch\05_kibana_dashboards\inspect_dashboard_data.php
& C:\php83\php.exe evidence\elasticsearch\05_kibana_dashboards\verify_saved_objects.php
& C:\php83\php.exe evidence\elasticsearch\05_kibana_dashboards\export_dashboards.php
```

The scripts use Laravel configuration at runtime for Elasticsearch/Kibana authentication. They do not print credentials, change the product index or mapping, or modify MySQL records.

## Evidence

- `01_index_verification.txt` — live index document count and required mapping field types.
- `02_mysql_elasticsearch_parity.txt` — MySQL/Elasticsearch totals and sample tenant/store counts.
- `03_data_view_verification.json` — data-view fields and aggregation compatibility.
- `04_dashboard_verification.txt` — saved objects, references, dashboard routes, and live UI values.
- `05_tenant_store_filter_verification.txt` — tested filter behavior and parity.
- `06_saved_objects_export_verification.txt` — export object counts and import summary.
- `screenshots/01_product_catalog.png` and `screenshots/02_multi_tenant.png` — captured Kibana dashboard views.

Cardinality visualizations are approximate Elasticsearch aggregations. The current readings (180 tenants and 200 stores) matched the authoritative exact MySQL distinct counts. Product status totals match MySQL exactly.

The dashboards use Kibana classic visualization saved objects rather than Lens objects; these were created and validated through Kibana 8.17's saved-object API. There are no search-performance or synchronization-monitoring dashboards. Names for tenants and stores are not in the product index, so IDs are shown.

No application/backend/frontend changes, mapping changes, index creation, reindexing, or business-record modifications were made for Checkpoint 5.
