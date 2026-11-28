# Core – változásnapló

## 2.0.0 (fejlesztés alatt)

- A modul váza: `module.json`, Composer path-csomag, `CoreServiceProvider`.
- Feature flagek (0.14): `FeatureFlags`, `ManagesFeatureFlags`, `TenantContext` szerződés, `FeatureFlagChanged` esemény, `feature:` middleware, `RequiresFeature`, `whenFeatureActive`, `ft:flag:*` parancsok, `core_feature_flags` tábla (migráció `2026_11_28_140000`).
- Bérlőkezelés (1.1): `tenants` tábla (migráció `2026_11_28_150000`), `Tenant` modell, `TenantStatus`, `CurrentTenantContext`, `ManagesTenantContext`, `BelongsToTenant`, `TenantScope`, `MissingTenantContext`, `TenantAware`, sorfeladat- és ütemező-kontextus terjesztés.
- `Money`, ISO 4217 devizák, központi ÁFA-számító, ország- és ÁFA-törzs (1.7): `brick/money`-alapú `Money`/`Currency`/`RoundingRule`, `core_countries` és `core_vat_rates` táblák (`2026_11_28_150000`, `2026_11_28_150100`), `CountryVatSeeder` (`ft:reference:seed`), `CountryRepository`, `VatRateResolver`, `VatCalculator`.
- Többnyelvűség és `Intl` formázás (1.6): `LocaleRegistry`, `LocaleResolver`, `IntlFormatter`, `TranslationCatalog` szerződések, `config/locales.php` (`en`, `hu`), `users.locale` oszlop (migráció `2026_11_28_160000`), `core` fordítási névtér, `ft:i18n:check` hiányzó-kulcs ellenőrzés.
- 1.6 QA-review: pontos `Intl` pénzformázás 2^53 felett, `Money` JSON `fractionDigits` mezővel, `ft:i18n:check` üres fordítás-, helyőrző- és nem használt kulcs-ellenőrzéssel, bérlőnyelv-gyorsítótár.
