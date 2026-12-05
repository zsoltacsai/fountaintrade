### 2026-12-02, Codex, VAT treatment katalógus
- Készült: VatTreatment, expand migráció ismert kódok backfilljével, explicit ország+kód seeder mapping és unknown kód teszt.
- Kipróbálva: git diff --check sikeres; migrációs PHPUnit teszt még nem futott.
- Következő: Core célzott teszt és statikus ellenőrzés.

# Core modul – ügynöki leírás

### 2026-12-02, Codex, ÁFA-kezelés static CI
- A PR CI Larastan-találatai alapján a számlasor előkészített tömb PHPDoc-ja kiegészült a `vat_treatment` kulccsal, és a kiállítási validáció az adatbázis stringet `VatTreatment` enumra alakítva hasonlítja. A migration teszt most a külső kulcs szülő országát is előkészíti.
- A fókuszált CI újrafuttatása még szükséges.

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Core modulra vonatkozik.

## Felelős

- Ügynök: **Core** (a `Contracts`, a közös események és a modul-leíró változtatása az **Architekt** feladata, lásd a terv 20. pontját).
- Ág: `module/core/<feladat>`, saját worktree-ben.

## Cél

A rendszer magja: bérlő, felhasználó, szerepkör és jogosultság, belépés (kasszán gyors PIN), Entitlements (csomag szerinti modul- és korlát-engedélyezés), audit, értesítés, Money. Minden más modul erre épül (a terv 4. és 25. C pontja).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Váz: `module.json`, `composer.json` (`fountaintrade/module-core`, path-csomag), `src/Providers/CoreServiceProvider.php`, `tests/CoreModuleTest.php`.
- Bérlőkezelés (1.1, `src/Tenancy`, `src/Models/Tenant.php`, `src/Contracts/Tenancy`): `tenants` tábla (alapértelmezett `HU`/`HUF`, egyedi/generált `slug`, `status`, `settings`, `secrets` `encrypted:array` casttal és `$hidden` védelemmel, `SoftDeletes`); `CurrentTenantContext` (`TenantContext` és `ManagesTenantContext` kötése `CoreServiceProvider`-ben); `BelongsToTenant` trait + `TenantScope` (kontextus nélküli olvasás és létrehozás — kézi `tenant_id` megadással is — `MissingTenantContext` kivételt dob, `creating`/`updating`/`deleting` őrök, `withoutTenantScope()`, `forTenant()`); sorfeladat- és ütemező-terjesztés (`TenantQueuePropagator`, `TenantQueuePayloadHook`, `TenantAware`, `ManagesTenantContext::forEachTenant()`, `ScheduledEvent::forTenant()` — utóbbi csak in-process `Schedule::call()`/`Schedule::job()` feladatokra érvényes, `Schedule::command()` alprocesszre `LogicException`-t dob).
- Felhasználók, hitelesítés és meghívás (1.2): `core_tenant_user` pivot tábla és `TenantUser` modell (`TenantMembershipStatus`, `(tenant_id, user_id)` egyedi kulcs, `User::resolveRelationUsing('tenants', ...)` a modulhatárok megtartásával, `Tenant::users()`); Fortify e-mail + jelszó belépés, regisztráció kisbetűs e-mail normalizálással, `MustVerifyEmail`, jelszó-visszaállítás, TOTP 2FA (aktiválás, megerősítés, kód- és egyszer használatos helyreállító kódos belépés, kikapcsolás), `SameSite=Lax` munkamenet-süti, CSRF, rate limit (`login`, `two-factor`, `password-reset`, `registration`, `invitation-accept`, `invitation-send`); `core_tenant_invitations` tábla + `TenantInvitation` (`BelongsToTenant`, SHA-256 `token_hash` `$hidden`-nel, `TenantInvitationService`, `TenantInvitationPolicy`, `TenantInvitationMail` szinkron küldéssel, `TenantInvitationController`, `AcceptTenantInvitationController`, `core::invitations` `en`/`hu` fordítások, `auth/AcceptInvitation` és `core/Invitations` Inertia nézetek).
- Feature flagek (0.14, `src/Features`, leírás: `ft-feature-flags` skill): definíció a modulok `module.json` `features` kulcsában, érték a `core_feature_flags` táblában (platform, bérlő, felhasználó), Redis-cache hatókörönként; `feature:` route-middleware (kikapcsolva 404, a hitelesítés előtt), `features` Inertia shared prop, `RequiresFeature` job-middleware, `whenFeatureActive` ütemező-makró, `ft:flag:list|enable|disable|purge`.
- Money, ISO 4217, ország- és ÁFA-törzs, központi ÁFA-számító (1.7): `brick/money`-alapú egész-számú `Money` és `Currency` (`HUF` 0 tizedesjegy, `EUR`/`USD`/`GBP`/`CZK`/`PLN`/`RON`/`SEK`/`DKK` 2 tizedesjegy), egységes kerekítési szabályok (`HalfUp`, `HalfEven`, `Cash5` 5 Ft-os készpénz, `Ending90` 0,90 / ...90), `core_countries` és `core_vat_rates` táblák, `CountryVatSeeder` (`ft:reference:seed`, EU 27 + `GB` + `US`), dátum szerinti ÁFA-kulcs feloldás (`valid_from` / `valid_to`), tételenkénti (`PerLine`) és összesített (`Aggregate`) ÁFA-számítás, valamint arányos bruttó felosztás (`allocateGross`).
- Többnyelvűség és `Intl` formázás (1.6, `src/I18n`, `src/Contracts/I18n`, `lang/`, leírás: `ft-i18n` skill): `config/locales.php` (`en`, `hu`), `ConfigLocaleRegistry`, `RequestLocaleResolver` (útvonal → `users.locale` → munkamenet → bérlő → `Accept-Language` → alapértelmezés), `PhpIntlFormatter` (`NumberFormatter`, `IntlDateFormatter`, `Money`), `FileTranslationCatalog` és `ft:i18n:check` (hiányzó kulcs, a CI `lint` lépésében); a `core` fordítási névtér (`core::i18n.*`); a `users.locale` oszlop migrációja (`2026_11_29_100000`). Az alkalmazás-rétegben: `SetLocale` middleware, `LocaleController` (`POST /locale`), `UpdateLocaleRequest`, `i18n` Inertia shared prop; frontenden `vite-i18n.ts`, `useI18n()`, `lib/intl.ts`, `LocaleSwitcher.vue`.
- Szerepkörök és jogosultságok (1.3, `src/Authorization`, `src/Contracts/Authorization`, leírás: `ft-permissions` skill, mátrix: `docs/permissions.md`): `spatie/laravel-permission` 8.5.1 csapat-módban (csapat = bérlő, `TenantContextTeamResolver`), `core_permissions`, `core_roles` (rendszer-szerepkör `tenant_id = NULL`, egyedi szerepkör a bérlőé), `core_model_has_roles`, `core_model_has_permissions`, `core_role_has_permissions` (migráció `2026_11_29_110000`); `PermissionCatalog` (a `module.json` `permissions` kulcsából, alapkiosztás-ellenőrzéssel már a bootkor; `unused_since` jelölésű, megszüntetett jogosultságokkal), `PermissionSynchronizer`, `ft:permissions:sync` (expand lépés a `ft:migrate`-ben) és `ft:permissions:prune` (a `ft:migrate --contract` lépése, csak a `ContractPolicy` szerint lejárt jelölt jogosultságot törli), `TenantPermissionResolver` (kérésenként egy lekérdezés, bérlő + felhasználó szerinti memória), `Gate::before` horog a deklarált kulcsokra, `TenantRoleManager` (kiosztás, szerepcsere, eltávolítás, tulajdonosátadás, utolsó tulajdonos zár, jogosultság-tartalmazás), `CustomRoleService`, `RequireOwnerTwoFactor` (a `web` csoportban), `TenantMemberController`, `TenantRoleController`, `TenantSettingsController` (JSON, flag mögött), `core::roles` fordítások; a meghívó szerepet ad elfogadáskor, legfeljebb a meghívó szintjén (elfogadáskor újra ellenőrizve). Az alkalmazás-rétegben: `auth.permissions` Inertia prop, `usePermissions()`, `NavItem.permission`.
- Entitlements (1.8, `src/Entitlements`, `src/Contracts/Entitlements`, `config/entitlements.php`, `lang/*/entitlements.php`): 4 csomag (`start`, `business`, `premium`, `friend` rejtett) és 2 kiegészítő (`marketplace`, `ai`) a `core_plans` és `core_addons` táblákban, `PlanSeeder` (`ft:plans:seed`, a `ft:migrate` expand lépése) fix nettó `Money` minor unit árakkal (`HUF`, `EUR`, `GBP`, `USD`), alapértelmezett korlátokkal (`locations`, `registers`, `users`, `products`, `storage_mb`, plusz addon-korlátok: `marketplace_channels`, `marketplace_monthly_orders`, `ai_monthly_budget_cents`, `marketplace` +3072 MB) és alapértelmezett modulokkal/funkciókkal; bérlői csomag-, kiegészítő-, korlát- és funkció-felülbírálások (`core_tenant_entitlements`, `BelongsToTenant`) és bérlői modul-kapcsolók (`core_tenant_modules`, `BelongsToTenant`); `EntitlementService` (`hasModule`, `canUseFeature`, `limit`, `withinLimit`, `assertWithinLimit`, `enableModuleForTenant`, `disableModuleForTenant`, `resetModuleForTenant`, `assignPlanForTenant`, `setAddonsForTenant`, `setLimitOverrideForTenant`, `setFeatureOverrideForTenant`); `EntitlementCache` (kék-zöld-kompatibilis primitív tömbök a Redisben `catalog:v1` és `tenant:{id}:v1` kulcsokkal, automatikus érvénytelenítéssel); `entitlement:` (`EnsureEntitled`) route-middleware (tiltottnál 403, kontextus nélkül 404).
- Bérlőválasztás belépés után (1.4, `src/Tenancy/TenantSelector.php`, leírás: `ft-tenancy` skill „Bérlőválasztás”): a kiválasztott bérlő a munkamenetben (`core.tenant`: a bérlő azonosítója és egy választásonként új kulcs); `ResolveSelectedTenant` (a `web` csoportban, a `StartSession` után) minden kérésnél újraellenőrzi a tagságot és a bérlő állapotát, egyetlen választható bérlőnél automatikusan választ; `tenant` route-middleware (`EnsureTenantIsSelected`: választóoldal vagy 409, régi lap kulcsával írás 409 + Inertia teljes újratöltés); `TenantSelectionController` (`GET /app/tenants`, `POST /app/tenants/{id}/switch`, `throttle:tenant-switch`, session regenerate + új CSRF-token); `tenancy` Inertia shared prop; `TenantSwitched` esemény; `core_tenant_user.last_selected_at` (a legutóbb használt elöl a választóban); a tulajdonosi 2FA a kiválasztott bérlőre; a `dashboard`, a meghívó-, tag-, szerepkör- és bérlőbeállítás-útvonalak a kiválasztott bérlőben futnak; `core::tenancy` fordítások; frontenden `TenantSwitcher.vue` (sidebar fejléc), `core/SelectTenant.vue`, `lib/tenantSelection.ts` (`X-Tenant-Selection` fejléc).
- Regisztráció országgal, céges adatokkal és jogi elfogadással (1.5, `src/Registration`, leírás: `ft-tenancy`, `ft-security` skill): `TenantRegistrationService` (`TenantRegistration` szerződés) egy tranzakcióban hozza létre a `User`-t, a `Tenant`-ot (ország szerinti alapdeviza, bérlőnyelv), a `TenantProfile`-t (a terv 6. pontjának vállalkozási és számlázási mezői; a `TenantInvoiceProfileDirectory` ezt bérlő-szűrt, számlázási DTO-ként adja az Invoicingnek), az aktív tagságot és az `Owner` szerepet (`TenantRoleManager::assign`), majd `TenantCreated` eseményt ad; a jogi elfogadás (ÁSZF + adatvédelem, verzió + időbélyeg a `users`-en, opcionális hírlevél-hozzájárulás) kötelező. Ország-függő szabályok: magyar adószám (`12345678-1-23`) és bankszámla-formátum, `group_tax_number` és `statistical_code` csak `HU`, más országnál a `core_countries` `tax_id_format`/`address_format` mintái szerinti validáció, `KATA` ÁFA-állapot más országnél tiltva. A `NavTaxpayerLookup` (`TaxpayerLookup` szerződés) a NAV Online Számla `queryTaxpayer` végpontját hívja a `config/services.php` `nav` technikai felhasználójával (titok nem kerül naplóba vagy válaszba); a `POST /register/taxpayer-lookup` vendég-útvonal (`throttle:taxpayer-lookup` 10/perc IP-nként) `found`/`not_found`/`not_configured`/`unavailable` státuszt ad, a kézi kitöltés mindig él. A regisztráció után az egyetlen bérlő automatikusan kiválasztódik a munkamenetben (1.4 `TenantSelector`). Az alkalmazás-rétegben: `RegisterResponse` (munkamenet-aktiválás), `Register.vue` ország-lépés és NAV-előtöltés.
- Audit napló és értesítési alap (1.9, `src/Audit`, `src/Notifications`, `src/Contracts/Audit`, `src/Contracts/Notifications`, leírás: [`docs/audit.md`](../../docs/audit.md)): `core_audit_logs` tábla (bővítő migráció `2026_11_29_140000`; `tenant_id` nullable a platformszemélyes eseményekhez, `actor_id`/`actor_type`, `action`, `subject_type`/`subject_id`, `context` json, `ip`, `user_agent`, `occurred_at`; indexek `(tenant_id, occurred_at)`, `(action, occurred_at)`, `(subject_type, subject_id)`); `AuditLog` szerződés (`record`, `recent`) és `AuditLogger` megvalósítás, `AuditEntry`/`AuditRecord` értékobjektum, `AuditContextSanitizer` (kulcs szerinti titoktakarítás, beágyazott tömbökben is); a naplózás soha nem dob kivételt, hiba esetén csak az action és a kivétel osztálya kerül a naplóba. A domaineseményeket a `RecordAuditEvent`, a hitelesítési eseményeket a `RecordAuthenticationEvent` hallgató naplózza (`auth.login`, `auth.logout`, `auth.failed` e-mail-hashsel, `auth.two_factor.failed`, `tenant.created`, `tenant.switched`, meghívó-, szerep-, csomag-, modul-, entitlement- és feature flag-események); a bérlőbeállítás és az egyedi szerepkör, valamint a bérlőprofil létrehozása közvetlenül naplózódik. Értesítés: `core_notifications` tábla (bővítő migráció `2026_11_29_140100`, `BelongsToTenant`), `CoreNotification` (a Laravel `DatabaseNotification` leszármazottja), `NotificationCenter` szerződés (`send`, `notificationModel`) és `NotificationService`; a `User::notifications()` a bérlői táblára mutat; működő példa a `TenantCreated` utáni `TenantWelcomeNotification` a tulajdonosnak (`core::notifications.welcome.*`, en/hu). Megőrzés: `core_audit.retention_days` és `ft:audit:prune` (`--days`, `--dry-run`, naponta ütemezve).
- A modult az `App\Modules\ModuleManager` olvassa fel a `module.json`-ból, ellenőrzi, és regisztrálja a `providers` listában szereplő szolgáltatót.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\Tenancy\TenantContext`: `currentTenantId()`, `exists()` (valódi kötése a `CurrentTenantContext`, alapból `null`).
- `Contracts\Tenancy\ManagesTenantContext`: `set()`, `clear()`, `runAs()`, `forEachTenant()`.
- `Contracts\Tenancy\BelongsToTenant`, `TenantScope`, `MissingTenantContext` (`forEntitlements()`), `TenantAware`, `TenantStatus`, `TenantMembershipStatus`.
- `Contracts\Features\FeatureFlags`: `active(flag, ?FeatureContext)`, `defined(flag)`, `enabled(?FeatureContext)`.
- `Contracts\Features\ManagesFeatureFlags`: `set`, `forget`, `purge` (az Admin modul felülete is ezt hívja majd).
- `Contracts\Features\FeatureScope`, `FeatureScopeType`, `FeatureContext`, `FeatureChangeOrigin`, `UnknownFeatureFlag`, `RequiresFeature` (job-middleware).
- `Contracts\Tenancy\TenantInvoiceProfileDirectory::current()` (Invoicing Architekt-review): csak aktív tenant-kontextusban olvassa a `TenantProfile`-t; `MissingTenantContext`-et dob kontextus nélkül, `null`-t ha nincs profil. `TenantInvoiceProfile` csak számlázási mezőket ad át, kapcsolattartói személyes adatot nem.
- `Contracts\Tenancy\TenantRegistration` (1.5): `register(array $input): User` (validáció + tranzakció), `activateSession(Request, User)` (a regisztrációt követő bérlőválasztás), `viewData()` (a regisztrációs űrlap adatai: országok, cég-, ÁFA-, fizetési listák, jelszavak, jogi verziók).
- `Contracts\Tenancy\TaxpayerLookup` (1.5): `lookup(string $taxNumber): TaxpayerLookupResult` (`Found`, `NotFound`, `NotConfigured`, `Unavailable` státusz, lefordított üzenettel és előtöltött `TaxpayerData`-val).
- `Contracts\Tenancy\CompanyType`, `PaymentMethod`, `VatStatus`, `TaxpayerData`, `TaxpayerLookupStatus` (1.5; a `TenantStatus` és a `TenantMembershipStatus` 1.1/1.2 óta itt van).
- `Contracts\Legal\LegalDocuments` (2.1): `find(key, locale): ?LegalDocument`, `keys()`; a `Legal\MarkdownLegalDocuments` a `resources/legal/{locale}/*.md` fájlokat tölti be, a `config/legal.php` helyőrzőit behelyettesíti, Markdownból HTML-t készít (`<h2>` horgonyokkal és tartalomjegyzékkel).
- `Contracts\Privacy\ConsentLog` (2.2): `record(ConsentChoice)`; kategóriák `ConsentCategory` (`necessary`, `analytics`, `marketing`), a `DatabaseConsentLog` a `core_consent_logs` táblába ír (bérlő, felhasználó, visitor-azonosító, kategóriák, házirend-verzió, forrás, IP-hash, user agent), az IP-t HMAC-kel hashelve tárolja. Konfiguráció: `modules/Core/config/privacy.php` (`core_privacy.*`; a `ft:consent:prune` parancs a `consent_retention_days` szerint takarít, napi ütemezéssel).
- `Contracts\Calendar\NameDays` (1.11): `forDate(CarbonImmutable): list<string>`, `supports(string $locale)`; a `Calendar\HungarianNameDays` a `resources/name-days/hu.php` naptárból dolgozik (forrás és licenc: [`docs/name-days.md`](../../docs/name-days.md)).
- `Contracts\Money\Money`, `Currency`, `RoundingRule`, `CurrencyMismatch`, `UnknownCurrency`.
- `Contracts\Countries\CountryRepository`, `CountryData`, `CapabilityLevel`, `CountryNotFound`.
- `Contracts\Vat\VatCalculator`, `VatRateResolver`, `VatBreakdown`, `VatLineInput`, `VatCountryLineInput`, `VatSummary`, `VatRateSummary`, `VatRateData`, `VatRoundingStrategy`, `VatRateNotFound`.
- `Contracts\I18n\LocaleRegistry`, `LocaleData`, `LocaleResolver` (`resolve()`, `forTenant()`: bérlőkontextust nem ellenőriz, a hívó felel érte), `IntlFormatter`, `IntlDateStyle`, `TranslationCatalog`, `TranslationAuditResult`, `UnsupportedLocale`.
- `Contracts\Authorization\TenantPermissions` (1.3; `GUARD = 'web'`): `allows(user, permission)`, `permissionsFor(user)`, `rolesFor(user)`, `hasRole(user, SystemRole)`, `defined(permission)`, `forget()`; mindig az aktuális bérlőre, aktív tagságra, bérlő nélkül üres.
- `Contracts\Authorization\SystemRole` (`owner`, `manager`, `cashier`, `accountant`; `isReadOnly()`, `allowsPermission()`, `names()`, `isReservedName()`).
- `Contracts\Authorization\PlatformAdministration` (1.3, csak a hely: `GUARD = 'platform'`, `isAdministrator()`; alapkötés `NoPlatformAdministration`, a 2.3 Admin modul köti újra).
- `Contracts\Entitlements\Entitlements` (1.8): `hasModule`, `canUseFeature`, `limit`, `withinLimit`, `assertWithinLimit`, `enableModuleForTenant`, `disableModuleForTenant`, `resetModuleForTenant`, `assignPlanForTenant`, `setAddonsForTenant`, `setLimitOverrideForTenant`, `clearLimitOverrideForTenant`, `setFeatureOverrideForTenant`, `clearFeatureOverrideForTenant`, `currentPlan`, `activeAddons`, `enabledModules`, `forget`.
- `Contracts\Entitlements\PlanRepository`, `PlanData`, `AddonData`, `PlanSlug`, `AddonSlug`, `LimitExceeded` (403 `HttpException` + JSON válasz), `PlanNotFound`, `AddonNotFound`.
- `Contracts\Audit\AuditLog` (1.9): `record(AuditEntry)`, `recent(?int $tenantId, int $limit): list<AuditRecord>`; `AuditEntry` (írás) és `AuditRecord` (olvasás) értékobjektum. A `recent()` explicit `tenantId`-ja belső, kiszolgálóoldali hívásra való.
- `Contracts\Notifications\NotificationCenter` (1.9): `send(User, Notification, ?int $tenantId)`, `notificationModel(): class-string<Model>`; a `User::notifications()` ezen a szerződésen keresztül a `core_notifications` táblára mutat.
- A többi szerződés (aktuális felhasználó) az 1. szakaszban készül, az Architekt ágán. A 0.14, 1.1, 1.3, 1.6, 1.7 és 1.8 szerződéseit a tulajdonos feladata kérte ezen az ágon (DoD P15 kivétel).

## Kiadott események

- `Events\FeatureFlagChanged` (flag, hatókör, előző és új érték, `actor`, `source`, `reason`, időpont); minden flag-változáskor. Az 1.9 audit napló erre köt rá.
- `Events\TenantInvitationCreated` (`invitationId`, `tenantId`, `invitedBy`, `role`, `occurredAt`, `toAuditContext()`), `Events\TenantInvitationAccepted` (`invitationId`, `tenantId`, `userId`, `role`, `occurredAt`, `toAuditContext()`), `Events\TenantInvitationRevoked` (`invitationId`, `tenantId`, `revokedBy`, `occurredAt`, `emailHash?`, `toAuditContext()`), `Events\TenantInvitationResent` (`invitationId`, `replacedInvitationIds`, `tenantId`, `resentBy`, `role`, `emailHash`, `occurredAt`, `toAuditContext()`); a `TenantInvitationCreated` is kapott opcionális `emailHash`-t. Az `emailHash` a kisbetűsített cím SHA-256 értéke (`TenantInvitation::hashEmail()`).
- `Events\RoleAssigned`, `Events\RoleRevoked` (1.3; `tenantId`, `userId`, `role`, `systemRole`, `actorId`, `occurredAt`, `toAuditContext()`): kiosztás, szerepcsere, eltávolítás, tulajdonosátadás, meghívó-elfogadás. Az 1.9 audit napló erre köt rá.
- `Events\TenantSwitched` (1.4; `tenantId`, `userId`, `previousTenantId`, `automatic`, `occurredAt`, `toAuditContext()`): minden bérlő-kiválasztáskor (kézi váltás és automatikus választás). Az 1.9 audit napló erre köt rá.
- `Events\TenantCreated` (1.5; `tenantId`, `userId`, `countryCode`, `occurredAt`): a regisztráció tranzakciója után, minden bérlő-létrehozáskor. Az 1.9 audit napló erre köt rá.
- `Events\PlanChanged`, `Events\TenantModuleEntitlementChanged`, `Events\TenantEntitlementOverridden` (1.8; `tenantId`, `actor`, `source`, `occurredAt`, `toAuditContext()`). Az 1.9 audit napló erre köt rá.

## Figyelt események

- `FeatureFlagChanged` → `LogFeatureFlagChange` (`feature_flag.changed` naplóbejegyzés) és `RecordAuditEvent` (audit sor, `feature_flag.changed`).
- `TenantInvitationCreated`/`Accepted`/`Resent`/`Revoked`, `RoleAssigned`/`RoleRevoked`, `TenantSwitched`, `TenantCreated`, `PlanChanged`, `TenantModuleEntitlementChanged`, `TenantEntitlementOverridden` → `RecordAuditEvent` (a művelet–esemény leképezés a [`docs/audit.md`](../../docs/audit.md)-ban).
- `Illuminate\Auth\Events\Login`, `Logout`, `Failed` és `Laravel\Fortify\Events\TwoFactorAuthenticationFailed` → `RecordAuthenticationEvent`; a `Login` a munkamenet bérlő-választását is törli.
- `TenantCreated` → `SendTenantWelcomeNotification` (`TenantWelcomeNotification` a tulajdonosnak, a címzett nyelvén; hiba esetén csak naplóz).
- `JobProcessing` → a spatie katalógus memóriabeli másolata eldobva (a worker friss adatot lát); `User::deleted` → a felhasználó szerep-kiosztásai törölve.

## Beállításkulcsok

- Bérlői beállítás: `settings.locale` (a bérlő alapnyelve, ha a felhasználónak nincs saját nyelve; ennek hiányában az ország `default_locale` értéke; 1.3-tól a `PATCH /app/settings/tenant` is írja). Konfiguráció: `locales.default`, `locales.fallback`, `locales.supported` (`config/locales.php`), `features.cache_store`, `features.cache_ttl` (300), `features.cache_prefix` (`modules/Core/config/features.php`); `core_tenancy.invitations.ttl_days` (7) (`modules/Core/config/tenancy.php`; a kiosztható szerepek listája 1.3-tól nem konfiguráció, hanem a jogosultság-tartalmazásból jön); `core_audit.retention_days` (365, `modules/Core/config/audit.php`; 0 vagy negatív érték: nincs takarítás); `permission.*` (`modules/Core/config/permission.php`, a `CoreServiceProvider` írja felül a spatie alapértékét: `core_` táblák, `tenant_id` csapatkulcs, `cache.key` `core:permissions:catalog:v1`); `deploy.expand_commands` és `deploy.contract_commands` (a Core felveszi a `ft:permissions:sync`-et, a `ft:plans:seed`-et és a `ft:permissions:prune`-t); `entitlements.cache_store`, `entitlements.cache_ttl` (300), `entitlements.cache_prefix` (`modules/Core/config/entitlements.php`); `core_tenancy.legal.terms_version` és `privacy_version` (a regisztráció rögzíti a `users`-ben, 1.5); `services.nav.*` (`base_url`, `login`, `password`, `signing_key`, `tax_number`, `timeout`, `software.*` – a NAV `queryTaxpayer` technikai felhasználója, 1.5; a titkok csak környezeti változóból jönnek). A `settings` kulcs (beállítás-séma) akkor kerül a `module.json`-ba, amikor az első beállítás megjelenik.

## Jogosultságok (1.3)

- A `module.json` `permissions` kulcsa: `core.members.view`, `core.members.manage`, `core.invitations.manage`, `core.roles.view`, `core.roles.manage`, `core.settings.view`, `core.settings.manage`. A szerepkör × jogosultság mátrix: [`docs/permissions.md`](../../docs/permissions.md) (`## core`); minden cellát a `tests/Authorization/PermissionMatrixTest` HTTP-n át ellenőriz.
- Állapotváltoztató műveletek (DoD F4, az 1.9 audit kötéséhez): szerep kiosztása/cseréje, tag eltávolítása, tulajdonosátadás (`RoleAssigned`/`RoleRevoked`); egyedi szerepkör létrehozása/módosítása/törlése és a bérlőbeállítás módosítása (még esemény nélkül, nyitott pont).

## Feature flagek

- `core.invitations` (1.2, `since` 2.0.0): a meghívó-kezelő útvonalak (`/app/invitations` index, store, destroy) és a menüpont. Alapból ki; az 1.4 óta a kiválasztott bérlőben fut (`tenant` middleware), a bekapcsolásról Zsolt dönt (lásd „Nyitott feladatok”). Az elfogadó `/invitations/{token}` folyamat flag nélkül él. Törlés: a teljes bevezetés után legkésőbb két kiadáson belül.
- `core.members` (1.3, `since` 2.0.0): a tag- és szerepkör-kezelő JSON végpontok (`/app/members`, `/app/members/{id}/role`, `/app/members/{id}/ownership`, `/app/roles`). Alapból ki; az 1.4 óta a kiválasztott bérlőben fut; bekapcsolás a felület után.
- `core.tenant-settings` (1.3, `since` 2.0.0): `GET`/`PATCH /app/settings/tenant`. Alapból ki; az 1.4 óta a kiválasztott bérlőben fut; bekapcsolás a felület után.
- A bérlőválasztás (1.4) nincs flag mögött: a belépés utáni használat előfeltétele (indoklás a központi naplóban).
- A tesztek ezen felül tesztflagekkel (`defineFeature`) és a `tests/Fixtures/Modules/Pos` mintával dolgoznak.

## Táblák

- `users.locale` (1.6, `string(16)`, `nullable`; a migráció a Core modulban, `OnlineSchema` `INSTANT` algoritmussal).
- `users.phone`, `users.timezone`, `users.terms_accepted_at`, `users.terms_version`, `users.privacy_accepted_at`, `users.privacy_version`, `users.newsletter_consent_at` (1.5, `2026_11_29_130100`, `INSTANT`).
- `tenants` (bérlőtörzs: `id`, `name`, `slug`, `country_code`, `currency_code`, `status`, `settings`, `secrets`, időbélyegek, `deleted_at`).
- Előtag: `core_`.
  - `core_feature_flags` (flag, `scope_type`, `scope_id`, `enabled`, `changed_by`, `changed_from`; egyedi: flag + hatókör).
  - `core_tenant_user` (`id`, `tenant_id`, `user_id`, `status`, `joined_at`, `last_selected_at` (1.4, nullable, `2026_11_29_120000`, `INSTANT`), időbélyegek; egyedi: `tenant_id` + `user_id`).
  - `core_tenant_invitations` (`id`, `tenant_id`, `email`, `role`, `token_hash` egyedi, `invited_by`, `expires_at`, `accepted_at`, időbélyegek).
  - `core_tenant_profiles` (1.5; `tenant_id` egyedi FK → `tenants`, `company_type`, `legal_name`, `short_name`, `tax_number`, `group_tax_number`, `eu_vat_number`, `registration_number`, `statistical_code`, `vat_status`, `headquarters_*`, `mailing_address`, `bank_name`, `bank_account`, `iban`, `swift`, `contact_name`, `contact_email`, `contact_phone`, `invoice_notification_email`, `default_payment_method`, `default_payment_terms_days`, `timezone`; migráció `2026_11_29_130000`).
  - `core_countries` (1.7; `code` PK, nevek, alapdeviza, alapnyelv, időzóna, `capability_level`, `tax_id_format`, `address_format`).
  - `core_vat_rates` (1.7; `country_code` FK, `code`, nevek, `rate_basis_points`, `valid_from`, `valid_to`).
  - `core_permissions` (1.3; `name`, `guard_name`; egyedi: a kettő), `core_roles` (1.3; `tenant_id` nullable FK, `tenant_scope` tárolt számított oszlop = `coalesce(tenant_id, 0)`, `name`, `guard_name`; egyedi: `tenant_scope` + `name` + `guard_name`), `core_model_has_roles` és `core_model_has_permissions` (PK: `tenant_id` + szerep/jogosultság + modell), `core_role_has_permissions`.
  - `core_plans` (1.8; `slug` egyedi, `name_hu`, `name_en`, `is_public`, `sort_order`, `prices` JSON minor unit, `default_limits`, `default_modules`, `default_features`, `included_addons`), `core_addons` (`slug` egyedi, `prices`, `modules`, `features`, `limit_bonuses`, `plan_limits`), `core_tenant_entitlements` (`tenant_id` egyedi FK, `plan_id` FK, `addons`, `limit_overrides`, `feature_overrides`), `core_tenant_modules` (`tenant_id` FK, `module`, `enabled`; egyedi: `tenant_id` + `module`).
  - `core_audit_logs` (1.9; `tenant_id` nullable, nincs FK; `actor_id`, `actor_type`, `action`, `subject_type`, `subject_id`, `context` json, `ip`, `user_agent`, `occurred_at`, `created_at`; indexek `(tenant_id, occurred_at)`, `(action, occurred_at)`, `(subject_type, subject_id)`). A platformszintű események `tenant_id = NULL` értékkel itt vannak; nincs külön `core_system_events` tábla (döntés: `docs/audit.md`).
  - `core_notifications` (1.9; `id` uuid, `tenant_id` FK cascade, `type`, `notifiable_type`/`notifiable_id`, `data`, `read_at`, időbélyegek; index `(tenant_id, read_at)`); a `CoreNotification` `BelongsToTenant`.
- A többi tábla (a starter kit `users`, `sessions` stb. táblái az alkalmazás `database/migrations` mappájában vannak; ezek áthelyezése az 1. szakasz döntése).

## Nyitott feladatok

- A `core.invitations` flag bekapcsolása (döntve, 2026-12-04, Zsolt: a meghívók engedélyezettek): a flag értéke futásidejű és környezetenkénti, a kódban nincs alapérték, ezért a bekapcsolás a telepített környezetben történik (`ft:flag:enable core.invitations --reason="..."`), a pilot-telepítés lépéseként. Előtte a DoD szerinti böngészős végigjátszás kell (a meghívó felület csak HTTP-tesztekkel van kipróbálva). A `core.members` és a `core.tenant-settings` a felület után; utána a flagek törlése.
- Böngészős végponttól végpontig próba a bérlőválasztásra (belépés, választás, váltás a sidebarban, két lap): a Playwright a CI-ben még nincs (DoD F2).
- Felfüggesztett bérlő most nem választható (404, a választóban sem látszik); ha neki fizetési vagy tájékoztató oldal kell, az az előfizetés feladata.
- Tag-, szerepkör- és bérlőbeállítás-felület (Vue), a jogosultságok felhasználói feliratai (`core::permissions.*`).
- Egyedi szerepkör csak a Prémium (és Barát) csomagban: az `Entitlements::canUseFeature('core.custom-roles')` (1.8) elkészült, a `CustomRoleService`-be és `TenantRoleController`-be kötése a regisztrációkori csomag-hozzárendeléssel (1.5) együtt történik.
- Rendszergazda (platform guard, `PlatformAdministration` valódi kötése) és a rendszergazdai 2FA: 2.3.
- Audit olvasó felület: a bérlői napló a `Contracts\Audit\AuditLog::recent()`-en, az admin/platform nézet (a `tenant_id = NULL` sorokkal) a 2.3 Admin modulban. A napló írása kész, a felület nem.
- Értesítési központ felülete (lista, olvasott jelölés, törlés) a `core_notifications` táblán; a szerződés (`NotificationCenter`) és a működő példa kész.
- Külön `core_system_events` tábla csak akkor, ha a rendszeresemények más olvasási jogot vagy életciklust kapnak; most a `core_audit_logs` `tenant_id = NULL` sorai.
- A bérlőprofil módosító végpontja még nincs (a regisztráció hozza létre); amikor elkészül, a módosítást eseménnyel vagy közvetlen naplózással kötelező auditálni.
- A `ft:audit:prune` nincs a `deploy.contract_commands`-ban (az a séma contract lépéseire való); nyitott kérdés, hogy a telepítőnek kell-e külön adattakarító lépés.
- Kilépés a bérlőből a tag saját kérésére (a szolgáltatás tudja, HTTP-végpont nincs; most a `core.members.manage` kell hozzá).
- A `Welcome.vue` (a starter kit bemutatóoldala) még angol; a valódi nyitóoldallal együtt kap kulcsokat, addig az `ft:i18n:check` nem jelzi (nincs benne `t()` hívás).
- A meghívó-elfogadó oldal (`AcceptInvitation.vue`) vendégnél a munkamenet vagy a böngésző nyelvén jelenik meg, nem a meghívólevél nyelvén; ha kell, a meghívó nyelvét a meghívóban is el lehet tárolni (új oszlop, külön migráció).
- A `module.json` `provides`, `plans` mezőinek kitöltése, amikor az első funkció elkészül.
- Admin modul: flag-kezelő felület a `ManagesFeatureFlags` szerződésen át (csomag szintű flag a terv 9. pontjából az Entitlements-szel együtt dől el).

## Szerződés-igények

- **Architekt:** a `FeatureCatalog` és (1.3-tól) a `PermissionCatalog` közvetlenül az `App\Modules\ModuleManager` és az `App\Modules\ModuleFeature`/`ModulePermission` osztályokra függ (a `tests/Architecture/ModuleBoundaries.php` jelenlegi phpat-szabályai csak az `App\Http` névteret tiltják a modulokból, az `App\Modules`-t nem). A modulrendszer következő érintésekor érdemes egy szerződés (`Contracts`) mögé tenni, vagy a phpat-szabályokat kiterjeszteni rá.

## Átadási napló

### 2026-12-05, Claude, meghívó újraküldés és visszavonás naplózása (`feat/audit-invitations-nav-credentials`)
- Készült: a meglévő audit mechanizmusra (`AuditLog`, `RecordAuditEvent`) kötve: új `Events\TenantInvitationResent` esemény és `tenant.invitation.resent` naplóbejegyzés (a lecserélt meghívók azonosítói + az új azonosító, aktor, bérlő, idő); a `TenantInvitationService::create()` a lecserélt, el nem fogadott meghívók azonosítóit a törlés előtt összegyűjti, és csak akkor ad ki `Resent` eseményt, ha volt lecserélt. A `Created`/`Resent`/`Revoked` kontextus `email_hash`-t (SHA-256) kapott; a token és a nyers e-mail nem kerül a naplóba. A létrehozás és a visszavonás eseménye már korábban is naplózódott, de a visszavonás auditsorára nem volt teszt.
- Szerződésváltozás: új közös esemény `Events\TenantInvitationResent`; `TenantInvitationCreated` és `TenantInvitationRevoked` opcionális, utolsó `emailHash` paramétert kapott (visszafelé kompatibilis); `TenantInvitation::hashEmail()`. Nincs új tábla, migráció vagy beállításkulcs.
- Kipróbálva: `AuditTenantActivityTest` (újraküldés, visszavonás, bérlői elkülönítés, token és e-mail nincs a naplóban), `TenantInvitationTest`.
- Nincs kipróbálva: böngészőben nem; audit-olvasó felület nincs (a napló írása kész).

### 2026-12-05, Claude, meghívólista állapota és hibaoldalak (`fix/error-pages-and-ui-polish`)
- Készült: a `TenantInvitationController::serializeInvitation` `status` mezőt ad (`accepted` / `expired` / `pending`), a `Invitations.vue` állapotjelvényt, dátumsort (`core::invitations.dates.*`) és üres állapotot (`core::invitations.empty.*`) mutat, en/hu. A lejárt vagy felhasznált meghívó (410) és a rossz fiókkal elfogadott meghívó (403) az `app/` rétegbeli közös hibaoldalt kapja (`ErrorPage`, `RenderClientErrors`, `resources/views/errors/page.blade.php`); debug módban sem a Symfony oldal jön (~1 MB), hanem a rövid, fordított oldal. A `ft-feature-flags` skill leírja, hogy a `ft:flag:enable|disable` hatókör (`--platform`, `--tenant`, `--user`) nélkül hibával áll le.
- Kipróbálva: `TenantInvitationTest` (állapot JSON-ban és Inertiában, üres lista, szövegek mindkét nyelven, 410 debug módban <20 KB és nem szivárog, 403 oldal); böngészőben (390 px) a lista három állapota és a magyar 410 oldal.
- A meghívó visszavonásának és újraküldésének auditja: lásd a 2026-12-05 meghívó-audit bejegyzést.
- Következő: a visszavonás/újraküldés auditja (kész, lásd a 2026-12-05 meghívó-audit bejegyzést).

### 2026-12-01, Codex, Invoicing eladói profil-szerződés
- Készült: `TenantInvoiceProfileDirectory::current()` és `TenantInvoiceProfile`; csak aktív bérlő kontextusban olvas, a számlázási profiladatokat adja át, kapcsolattartói személyes adat nélkül.
- Kipróbálva: a tenant-szűrést az Invoicing HTTP-tesztek fedik; a GitHub CI még szükséges a PHP/Larastan ellenőrzéshez.
- Következő: a teljes Invoicing-szelet részeként CI, majd a szerződés használata a PDF/provider folyamatban.


Újabb bejegyzés kerüljön legfelülre.

### 2026-11-29, 1.9 audit napló és értesítési alap
- Készült: lásd „Jelenlegi állapot” (1.9), „Nyilvános szerződések”, „Kiadott események”, „Figyelt események”, „Beállításkulcsok”, „Táblák”; migrációk `2026_11_29_140000_create_core_audit_logs_table` és `2026_11_29_140100_create_core_notifications_table` (expand); `Contracts\Audit\{AuditLog, AuditEntry, AuditRecord}`, `Contracts\Notifications\NotificationCenter`; `AuditLogger`, `AuditContextSanitizer`, `RecordAuditEvent`, `RecordAuthenticationEvent`, `NotificationService`, `CoreNotification`, `TenantWelcomeNotification`, `SendTenantWelcomeNotification`, `PruneAuditLogs` (`ft:audit:prune`); a meghívóesemények `occurredAt` és `toAuditContext` mezőt kaptak; a `CustomRoleService::delete()` aktort vár; a `User::notifications()` a bérlői táblára mutat; `core_audit.retention_days`.
- Kipróbálva: lásd a központi naplót.
- Nincs kipróbálva: audit- és értesítési felület böngészőben (nincs), valódi kék-zöld telepítés a két új migrációval, GitHub `CI Gate`.
- Következő: PR `CI Gate`, QA-review; az audit és az értesítési központ felülete.

### 2026-11-29, 1.5 regisztráció országgal, céges adatokkal és NAV-adószám előtöltéssel
- Készült: lásd „Jelenlegi állapot” (1.5), „Nyilvános szerződések”, „Kiadott események”, „Beállításkulcsok”, „Táblák”; migrációk `2026_11_29_130000_create_core_tenant_profiles_table` és `2026_11_29_130100_add_registration_fields_to_users_table` (expand, `INSTANT`); `Contracts\Tenancy\TenantRegistration`, `TaxpayerLookup`, `CompanyType`, `PaymentMethod`, `VatStatus`, `TaxpayerData`, `TaxpayerLookupResult`, `TaxpayerLookupStatus`; `TenantRegistrationService`, `TenantProfile`, `NavTaxpayerLookup`, `TenantCreated`; `TaxpayerLookupController` + `TaxpayerLookupRequest`, `throttle:taxpayer-lookup`; `core::registration` fordítások (en, hu) és `validation` kulcsok; az `App\Http\Responses\RegisterResponse`, a `Register.vue` ország-lépése és a `nav` konfiguráció (`config/services.php`, `.env.example`, `compose.prod.yaml`).
- Kipróbálva: lásd a központi naplót.
- Következő: PR `CI Gate`, QA-review; a regisztrációs űrlap böngészős E2E próba.

### 2026-11-29, 1.8 Entitlements (csomagok, kiegészítők, korlátok, modul-engedélyezés)
- Készült: lásd „Jelenlegi állapot” (1.8), „Nyilvános szerződések”, „Kiadott események”, „Beállításkulcsok”, „Táblák”; migráció `2026_11_29_120000_create_core_entitlement_tables` (expand).
- Kipróbálva: `docker compose run --rm ci` zöld (676 teszt, 3082 assertion; Pint 359 fájl; `ft:i18n:check` 374 kulcs; PHPStan + phpat 0 hiba; frontend; 89 bats), `scripts/ci-compat.sh` zöld (`d522c0a`, 655 teszt, 2898 assertion), MariaDB `migrate:fresh` → `rollback --step=1` → `migrate` → `ft:plans:seed` hibátlan; részletek a központi naplóban.
- Nincs kipróbálva: GitHub `CI Gate`, valódi külön konténeres Redis két szín között, `CustomRoleService` `core.custom-roles` bekötése (1.5 után).
- Következő: PR `CI Gate`, 1.4/1.5/1.9/2.3 kapcsolódó feladatok.

### 2026-11-29, 1.4 bérlőválasztás belépés után
- Készült: lásd „Jelenlegi állapot” (1.4), „Kiadott események”, „Figyelt események”, „Feature flagek”, „Táblák”; migráció `2026_11_29_120000_add_last_selected_at_to_core_tenant_user_table` (expand, `INSTANT`). A `TenantPermissionResolver::tenantsWhereUserHas()` megszűnt (csak az 1.3 ideiglenes 2FA-szabálya használta; nem szerződés).
- Kipróbálva: lásd a központi naplót.

### 2026-11-29, 1.3 QA-review javítások (PR #18)
- Készült: `unused_since` jelölés és `ft:permissions:prune` contract lépés a `ContractPolicy` szerint (a `ft:migrate --contract` futtatja); a meghívó elfogadásakor a meghívó jogosultsága és tagsága újra ellenőrizve; a jogosultság-deklaráció bootkor ellenőrizve; zárolás a tulajdonosátadásban és a tulajdonost érintő műveletekben egységes sorrendben; a mátrix-teszt minden jogosultságot deklaráló modulnál megköveteli a dokumentum-szakaszt és a HTTP-s mátrix-tesztet.
- Kipróbálva: lásd a központi naplót.

### 2026-11-29, 1.3 szerepkörök és jogosultságok
- Készült: lásd „Jelenlegi állapot” (1.3), „Nyilvános szerződések”, „Kiadott események”, „Jogosultságok”, „Feature flagek”, „Táblák”; migráció `2026_11_29_110000_create_core_permission_tables` (expand).
- Kipróbálva: lásd a központi naplót.
- Következő: 1.4 bérlőválasztás, utána a flagek bekapcsolása; a felületek.

### 2026-11-29, 1.6 magyar tegezés
- Készült: a `core::invitations` magyar szövegei tegezők (döntés: Zsolt, 2026-11-28); `ft:i18n:check` magázó-heurisztika (`FileTranslationCatalog::FORMAL_ADDRESS`, `TranslationAuditResult::$formalAddressByLocale`).
- Kipróbálva: lásd a központi naplót.

### 2026-11-29, 1.6 a main (PR #16) behúzása után: meghívók fordítása, maradék felületek, validáció
- Készült: `origin/main` merge (a `users.locale` migráció átnevezve `2026_11_29_100000`-ra az azonos időbélyegű `create_core_tenant_user_table` miatt); `core::invitations` kulcsok a két meghívóoldalhoz, a menüponthoz és a szerepkörnevekhez (en, hu, magázó hu szöveg); a meghívólevél nyelve: a meghívott meglévő fiókjának nyelve → a bérlő nyelve (`LocaleResolver::forTenant()`) → a meghívó nyelve → alapértelmezés, a lejárat `IntlFormatter`-rel, a szerepkör lefordítva; `errors.forbidden` (nem használt) törölve; `InvitationMailLocaleTest`.
- Kipróbálva: lásd a központi naplót.
- Következő: PR `CI Gate`.

### 2026-11-29, 1.6 QA-review javítások (PR #17)
- Készült: `PhpIntlFormatter::formatCurrency()` pontos (nem `float`), `Money::jsonSerialize()` + `fractionDigits`, `TranslationAuditResult` + `emptyByLocale`, `placeholderMismatches`, `unusedKeys`, `FileTranslationCatalog` új ellenőrzései és `locale.<kód>` kötelező kulcs, `RequestLocaleResolver` bérlőnyelv-cache (`tenantCacheKey()`, `TENANT_LOCALE_TTL`), érvénytelenítés a `CoreServiceProvider`-ben; `MailLocaleTest`, bővített `IntlFormatterTest`, `CheckTranslationsCommandTest`, `LocaleSwitchingTest`.
- Kipróbálva: `docker compose run --rm -T ci` zöld (506 teszt, 2143 assertion); böngészős próba a profil- és fejléc-nyelvváltóval (részletek: `docs/handoff-log.md`).
- Nincs kipróbálva: a PR #16 meghívó-felületeinek fordítása (a #16 még nyitott).
- Következő: PR `CI Gate`.

### 2026-11-28, többnyelvűség, nyelvváltás, `Intl` formázás (1.6)
- Készült: `Contracts\I18n\{LocaleRegistry, LocaleData, LocaleResolver, IntlFormatter, IntlDateStyle, TranslationCatalog, TranslationAuditResult, UnsupportedLocale}`, `I18n\{ConfigLocaleRegistry, RequestLocaleResolver, PhpIntlFormatter, FileTranslationCatalog}`, `ft:i18n:check` parancs, `core` fordítási névtér (`lang/en/i18n.php`, `lang/hu/i18n.php`), `users.locale` migráció (`2026_11_29_100000`), valamint `LocaleSwitchingTest`, `IntlFormatterTest`, `CheckTranslationsCommandTest`.
- Kipróbálva: `docker compose run --rm -T ci` zöld (493 PHP-teszt, 2019 assertion; Pint 251 fájl; `ft:i18n:check` 71 kulcs; PHPStan/phpat 0 hiba; frontend; 89 bats-eset), `bash scripts/ci-compat.sh` zöld (`d98199a`, 393 teszt), `migrate:fresh` → `migrate:rollback --step=1` → `migrate` MariaDB-n 0.
- Nincs kipróbálva: GitHub Actions `CI Gate`, a nyelvváltó böngészőben, a bérlő `settings.locale` beállítása felületről (még nincs felülete).
- Következő: PR `CI Gate`.

### 2026-11-28, Core 1.2 QA-review javítások (PR #16)
- Javítva: az `owner` kikerült a meghívóval kiosztható szerepek közül (kérés-validáció és szolgáltatás-ellenőrzés, 422); a `/app/invitations` kezelői útvonalak és a menüpont a `core.invitations` flag mögé kerültek (kikapcsolva 404, az elfogadás él); az `AuthenticateSession` a `web` csoportban: jelszóváltás és -visszaállítás után a többi munkamenet kilép, az aktuális megmarad.
- Kipróbálva: lásd a központi naplót.
- Következő: 1.3 szerepmátrix (kiosztható szerepek), 1.4 után a flag bekapcsolása.

### 2026-11-28, Core 1.2 felhasználók, Fortify és meghívás
- Készült: lásd „Jelenlegi állapot”, „Nyilvános szerződések”, „Kiadott események”, „Táblák”; migrációk: `2026_11_28_160000_create_core_tenant_user_table`, `2026_11_28_170000_create_core_tenant_invitations_table` (expand); `User::tenants()` (`resolveRelationUsing`) és `Tenant::users()`; Fortify 2FA/regisztráció tesztbővítés; `TenantInvitationService`, `TenantInvitationPolicy`, `TenantInvitationMail`, HTTP végpontok és `invitation-accept`/`invitation-send` rate limiterek; `en`/`hu` fordítások (`core::invitations`); `AcceptInvitation.vue` és `Invitations.vue` (ideiglenes angol Vue szövegek az 1.6-ig).
- Kipróbálva: `docker compose run --rm -T ci` zöld (413 PHP-teszt, 1719 assertion; Pint 218 fájl; Larastan + phpat 0 hiba; `vite build` + `vp check` 79+67 fájl + `vue-tsc`; shellcheck + 89 bats); MariaDB `migrate:fresh`, `migrate:rollback --step=2`, `migrate` hibátlan; `scripts/ci-compat.sh` (`ad983ea` az új sémán) zöld (`ft:smoke` és 370/370 teszt, 1403 assertion).
- Nincs kipróbálva: böngészős E2E (Playwright / T3 preview), valódi SMTP küldés (Mailpit; tesztben `Mail::fake()`), Tulajdonos/Admin kötelező 2FA kikényszerítése (1.3/2.3) és munkamenet-alapú bérlőváltó (1.4).
- Következő: 1.3 szerepkörök és jogosultságok, 1.4 bérlőválasztás belépés után.

### 2026-11-28, Money, ISO 4217, központi ÁFA-számító, ország- és ÁFA-törzs (1.7)
- Készült: `brick/money` (`0.15.2`), `Contracts\Money\{Money, Currency, RoundingRule, CurrencyMismatch, UnknownCurrency}`, `Contracts\Countries\{CountryRepository, CountryData, CapabilityLevel, CountryNotFound}`, `Contracts\Vat\{VatCalculator, VatRateResolver, VatBreakdown, VatLineInput, VatCountryLineInput, VatSummary, VatRateSummary, VatRateData, VatRoundingStrategy, VatRateNotFound}`, `core_countries` és `core_vat_rates` migrációk (`2026_11_28_150000`, `2026_11_28_150100`), `CountryVatSeeder` (`ft:reference:seed`), `EloquentCountryRepository`, `EloquentVatRateResolver`, `VatCalculatorService`, valamint `MoneyTest`, `VatCalculatorTest`, `CountryRegistryTest`.
- QA-review javítások (PR #14): `VatCalculatorService` elutasítja a `Cash5`/`Ending90` szabályokat és a negatív `allocateGross` tételeket; táblák `core_countries`/`core_vat_rates` előtagra cserélve; `EloquentVatRateResolver` dátum-normalizálása `config('app.timezone')`-ra állítva.
- Kipróbálva: `docker compose run --rm -T ci` zöld (446 PHP-teszt, 1726 assertion; Pint 211 fájl; PHPStan/phpat 0 hiba; frontend; 89 bats-eset), `migrate:fresh` → `migrate:rollback --step=2` → `migrate` MariaDB-n 0.
- Nincs kipróbálva: GitHub Actions `CI Gate`, külső modulból történő hívás, 1.x tárbeli közvetlen összevetés.
- Következő: PR `CI Gate`, majd 1.5.

### 2026-11-28, Core 1.1 QA-review javítások (PR #15)
- Javítva: `TenantQueuePayloadHook` egyszeri `Queue::createPayloadUsing` regisztráció (dinamikus `app()` feloldással, determinisztikus `'tenant_id' => null` kulccsal) és egyszeri figyelő-kötés (`TenantQueuePropagator::registerListeners`); `BelongsToTenant::creating` aktív `TenantContext` nélkül kézi `tenant_id`-nál is `MissingTenantContext`-et dob; `ScheduledEvent::forTenant()` `Schedule::command()` eseményre `LogicException`-t dob és dokumentálva lett.
- Kipróbálva: `docker compose run --rm -T ci` zöld (393 PHP-teszt, 1529 assertion; 89 bats; Pint 198 fájl, Larastan + phpat 0 hiba, frontend).

### 2026-11-28, Core 1.1 bérlőkezelés alap
- Készült: lásd „Jelenlegi állapot”, „Nyilvános szerződések”; migráció: `2026_11_28_150000_create_tenants_table` (expand); `Tenant` modell (`encrypted:array` secrets, `SoftDeletes`), `CurrentTenantContext`, `ManagesTenantContext`, `BelongsToTenant`, `TenantScope`, `MissingTenantContext`, `TenantAware`, `TenantQueuePropagator`, `ScheduledEvent::forTenant()`.
- Kipróbálva: `docker compose run --rm -T ci` zöld (391 PHP-teszt, 1516 assertion; 89 bats; Pint, Larastan + phpat, frontend), `scripts/ci-compat.sh` zöld (316/316), MariaDB `migrate:fresh`/`rollback`/`migrate` zöld; részletek a központi naplóban.
- Nincs kipróbálva: valódi Redis sor-driver külön `worker` konténerben és külön `schedule:work` folyamat.
- Következő: 1.2 felhasználók/belépés, 1.3 szerepkörök, 1.4 bérlőválasztás belépés után.

### 2026-11-28, 0.14 QA-review javítások
- Javítva: `PurgeFeatureFlags` definíció-ellenőrzés (`--undefined` nélkül definiálatlan flagnél `FAILURE`), védekező `FeatureScopeType::tryFrom` olvasás a `FeatureValueRepository`-ban, `MakeContractMigrationTest` célzott takarítása (ne törölje a Core migrációt), valamint a `FeatureCatalog` → `App\Modules` függőség feljegyzése az Architektnek.
- Kipróbálva: `docker compose run --rm ci`: minden lépés zöld (`compat` a worktree miatt kihagyva), 370 PHP-teszt (1403 assertion), 89 bats-eset, kilépési kód 0.

### 2026-11-28, Claude (Claude Code), feature flag rendszer (0.14)
- Készült: lásd „Jelenlegi állapot”, „Nyilvános szerződések”; migráció: `2026_11_28_140000_create_core_feature_flags_table` (új tábla, expand).
- Kipróbálva: a Core és a flag-tesztek MariaDB-n (`docker compose run --rm test`), részletek a központi naplóban.
- Következő: 1.1 `TenantContext`, 1.9 audit, Admin felület.

### 2026-11-27, Claude (Claude Code), modulváz (0.5)
- Készült: a Core modul váza és a `CoreServiceProvider`; a modul a gyökér `composer.json` path-repositoryjából (`modules/*`, symlink) töltődik be.
- Kipróbálva: `docker compose run --rm test` – a `CoreModuleTest` 3 tesztje zöld (a modul felderítése, a szolgáltató regisztrálása, a `module.json` és a `composer.json` verziójának egyezése).
- Következő: az 1. szakasz Core-feladatai (bérlő, felhasználó, Money, szerződések).
