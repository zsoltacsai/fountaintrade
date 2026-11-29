# Core – változásnapló

## 2.0.0 (fejlesztés alatt)

- A modul váza: `module.json`, Composer path-csomag, `CoreServiceProvider`.
- Feature flagek (0.14): `FeatureFlags`, `ManagesFeatureFlags`, `TenantContext` szerződés, `FeatureFlagChanged` esemény, `feature:` middleware, `RequiresFeature`, `whenFeatureActive`, `ft:flag:*` parancsok, `core_feature_flags` tábla (migráció `2026_11_28_140000`).
- Bérlőkezelés (1.1): `tenants` tábla (migráció `2026_11_28_150000`), `Tenant` modell, `TenantStatus`, `CurrentTenantContext`, `ManagesTenantContext`, `BelongsToTenant`, `TenantScope`, `MissingTenantContext`, `TenantAware`, sorfeladat- és ütemező-kontextus terjesztés.
- Felhasználók, hitelesítés és meghívás (1.2): `core_tenant_user` (migráció `2026_11_28_160000`), `core_tenant_invitations` (migráció `2026_11_28_170000`), `TenantUser`, `TenantMembershipStatus`, `TenantInvitation`, `TenantInvitationService`, `TenantInvitationPolicy`, `TenantInvitationMail`, `TenantInvitationController`, `AcceptTenantInvitationController`, `TenantInvitationCreated`/`Accepted`/`Revoked` események, `User` ↔ `Tenant` relációk, `en`/`hu` fordítások (`core::invitations`), `invitation-accept` és `invitation-send` rate limiterek.
- QA-review javítások (1.2, PR #16): `owner` nem osztható ki meghívóval; `core.invitations` feature flag a kezelői útvonalakon és a menüponton; `AuthenticateSession` a `web` csoportban (jelszóváltás és -visszaállítás után a többi munkamenet kilép).
- `Money`, ISO 4217 devizák, központi ÁFA-számító, ország- és ÁFA-törzs (1.7): `brick/money`-alapú `Money`/`Currency`/`RoundingRule`, `core_countries` és `core_vat_rates` táblák (`2026_11_28_150000`, `2026_11_28_150100`), `CountryVatSeeder` (`ft:reference:seed`), `CountryRepository`, `VatRateResolver`, `VatCalculator`.
- Többnyelvűség és `Intl` formázás (1.6): `LocaleRegistry`, `LocaleResolver`, `IntlFormatter`, `TranslationCatalog` szerződések, `config/locales.php` (`en`, `hu`), `users.locale` oszlop (migráció `2026_11_29_100000`), `core` fordítási névtér, `ft:i18n:check` hiányzó-kulcs ellenőrzés.
- 1.6 tegezés: tegező magyar szövegek, `ft:i18n:check` magázó-heurisztika (`formalAddressByLocale`).
- 1.6 a #16 után: `LocaleResolver::forTenant()`, a meghívólevél a meghívott, a bérlő vagy a meghívó nyelvén; a `users.locale` migráció új neve `2026_11_29_100000`.
- 1.6 QA-review: pontos `Intl` pénzformázás 2^53 felett, `Money` JSON `fractionDigits` mezővel, `ft:i18n:check` üres fordítás-, helyőrző- és nem használt kulcs-ellenőrzéssel, bérlőnyelv-gyorsítótár.
