# Core – változásnapló

## 2.0.0 (fejlesztés alatt)

- A modul váza: `module.json`, Composer path-csomag, `CoreServiceProvider`.
- Feature flagek (0.14): `FeatureFlags`, `ManagesFeatureFlags`, `TenantContext` szerződés, `FeatureFlagChanged` esemény, `feature:` middleware, `RequiresFeature`, `whenFeatureActive`, `ft:flag:*` parancsok, `core_feature_flags` tábla (migráció `2026_11_28_140000`).
- Bérlőkezelés (1.1): `tenants` tábla (migráció `2026_11_28_150000`), `Tenant` modell, `TenantStatus`, `CurrentTenantContext`, `ManagesTenantContext`, `BelongsToTenant`, `TenantScope`, `MissingTenantContext`, `TenantAware`, sorfeladat- és ütemező-kontextus terjesztés.
