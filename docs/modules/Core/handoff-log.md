# Core modul – átadási napló

A modul átadási naplója, az `AGENTS.md`-ből kiszervezve, változatlan bejegyzésekkel. Újabb bejegyzés felülre. A rövid, kötelező rész: [`modules/Core/AGENTS.md`](../../../modules/Core/AGENTS.md). A részletek: [`details.md`](details.md).

### 2026-12-07, Claude, S6 QA-javítás (`feat/data-protection-retention`)
- Új `core.notifications_unread` megőrzési szabály, index-igény a `docs/data-retention.md`-ben; részletek: [`docs/handoff-log.md`](../../handoff-log.md).
### 2026-12-07, Claude, Adatvédelmi alapok S6: megőrzési nyilvántartás (`feat/data-protection-retention`)
- Kiindulás: `main` (`3e57015`); a [`docs/data-protection.md`](data-protection.md) S6 szelete (D3, szabályok). Új tábla és migráció nincs.
- Készült: `Contracts\Privacy\RetentionPolicy`/`RetentionRule`/`RetentionRuleSource` (címke) és enumok; a Core szabályai a `config/retention.php`-ban (21 szabály, 10 modul); `ft:retention:report` (`--country`, `--json`, `--strict`); új takarítások: `ft:notifications:prune`, `ft:invitations:prune`, `queue:prune-failed` ütemezve; [`docs/data-retention.md`](data-retention.md).
- Döntések: a számviteli adatnak nincs törlő parancsa (teszt kényszeríti); az `account_lifetime` szabályok az S7/S8-ban futnak kérelemre; a lejárt export és a hozzáférési napló szabálya a saját szeletében kerül be; a szabályok szövege angol, mert nincs UI (a jelentés operátori parancs).
- Szerződésváltozás: additív, Core `Contracts\Privacy\Retention*`; modul nem módosult.
- Rés: a Billing `billing_trial_claims` táblát nem takarítja semmi (a jelentés `gap`-nek jelzi, a Billing feladata).
- Kipróbálva (Docker): `RetentionPolicyTest`, `RetentionReportTest`, `RetentionCleanupTest` (25 teszt, zöld); Pint helyben. A teljes PHPStan/phpat és a teljes tesztkészlet a CI-n.
- Nincs kipróbálva: a takarítások éles adatmennyiségen; a jogalapok és időtartamok jogi jóváhagyása.
- Következő: S4 (a #120 után), S7.

### 2026-12-07, Claude, S5 QA-javítás (`feat/data-protection-access-audit`)
- A deduplikációs kulcs a `TenantContext` bérlőjét használja; privát API PDF naplózása; az `ft:audit:prune` kiírja a hozzáférési határt is. Részletek: [`docs/handoff-log.md`](../../handoff-log.md). Kipróbálva: `PersonalDataAccessLogTest`, `PrivateApiPdfTest`, `AuditRetentionTest`.
### 2026-12-07, Claude, Személyes adat hozzáférési napló (7a. S5, `feat/data-protection-access-audit`)
- Lásd: [`docs/handoff-log.md`](../../handoff-log.md) (7a. S5), [`docs/audit.md`](../../audit.md). Kipróbálva: a modul tesztjei. Nincs kipróbálva: teljes PHPStan/phpat helyben.
### 2026-12-07, Claude, Adatvédelmi alapok S3: QA-javítások a #120-hoz (`feat/data-protection-consent-state`)
- A #120 QA-ja három észrevételt hozott; mindhárom javítva:
- (1) KÖZEPES: `Sec-GPC: 1` esetén az elemzés és a marketing is tiltott (`CookieConsentState::decision`, `ConsentController::store`), a napló és a süti is ezt rögzíti; tesztek: `ConsentStateTest`, `tests/Feature/ConsentTest.php`.
- (2) A süti-nyilvántartás szolgáltatót tart (`CookieDefinition::$provider`, `config/privacy.php` `provider`, `null`/`first_party` = első fél); a generált táblázat „Szolgáltató” oszlopot kapott (hu, en); tesztek: `CookieRegistryTest`.
- (3) A jogrendszer szerinti alapérték (az `defaults()` csak szigorú opt-in) tudatosan az S4-re halasztva: `docs/data-protection.md` S3/S4 sora és a PR „Eltérés a DoD-tól” pontja rögzíti.
- Kipróbálva: lásd a PR-t (helyi Pint, `ft:i18n:check`, az érintett tesztek). Nincs kipróbálva: teljes PHPStan/phpat helyben.

### 2026-12-07, Claude, Adatvédelmi alapok: a #116 (S2) QA-észrevételeinek javítása (`feat/data-protection-consent-state`)
- Az orchestrátor QA-ja öt alacsony súlyú észrevételt hozott a #116-ra; a javítás a #120 ágán (S3) készült, mert a #116 már a `main`-ben van, és ugyanaz az ág a #120 ütközését is feloldotta (`origin/main` beolvasva, mindkét oldal bejegyzése megmaradt).
- Javítva: a JSON-válasz `reviewed` jelzője; az `other` profil hatósági linkje; a határidők és évek `Intl`-formázása; az USA-állami törvénylista kiegészítése (tervezet-jelöléssel, `stateLawVerified`); a `forTenant(int)` szűk használata a Core `AGENTS.md`-ben.
- Szerződésváltozás: additív; a `PrivacyRegime` záró, alapértékes `stateLawVerified` mezőt kapott.
- Kipróbálva: lásd a PR-t (helyi Pint, `ft:i18n:check`, `PrivacyRegime*Test`); a teljes CI a GitHubon.
- Nincs kipróbálva: az új állami törvény-rövidítések (DE, IA, IN, KY, MD, MN, NE, NH, NJ, RI, TN) jogi ellenőrzése; a böngészős megjelenítés.

### 2026-12-07, Claude, Hozzájárulás szerveroldali állapota (7a. S3, `feat/data-protection-consent-state`)
- `ConsentState`, `CookieRegistry`, `ConsentLog::history`, `gpc` oszlop, generált süti-táblázat; részletek: [`docs/handoff-log.md`](../../handoff-log.md). Kipróbálva: `modules/Core/tests/Privacy`, `tests/Feature/ConsentTest`. Nincs kipróbálva: teljes PHPStan/phpat helyben.
### 2026-12-07, Claude, Jogrendszer-profilok (7a. S2, `feat/data-protection-regimes`)
- Új `Contracts\Privacy\PrivacyRegimes` és társai, `ConfigPrivacyRegimes`, `config/privacy-regimes.php`, `GET /app/settings/tenant/privacy`; részletek: [`docs/handoff-log.md`](../../handoff-log.md), [`docs/data-protection.md`](../../data-protection.md). Kipróbálva: `modules/Core/tests/Privacy` (32 teszt). Nincs kipróbálva: teljes PHPStan/phpat helyben.

### 2026-12-07, Claude, Core UI 2 QA-maradék (`chore/core-ui2-followups`)
- Készült: `AuditLog.vue` lapozás az alkalmazott szűrőkből; `docs/audit.md` (az `unreadNotifications` closure-prop nem lusta) és `docs/permissions.md` pontosítás; új tesztek: DST-határnap az audit nap-szűrőjén, nem-UUID értesítés-azonosító 404, csengő-számláló frissessége az olvasottnak jelölés után, 0 bérlő-kontextus nélkül. A „csengő-számláló elavul” QA-észrevétel nem reprodukálható (az átirányítás teljes oldalt kér).
- Szerződésváltozás: nincs. Kipróbálva: `NotificationCenterPageTest` (13), `AuditLogPageTest`, `vue-tsc`, `vp check`. Nincs kipróbálva: böngészős lapozás, teljes Core tesztkészlet (`CI Gate`).

### 2026-12-07, Claude, SZ1: hozzáférési mód és csak olvasható érvényesítés (Billing B5, `feat/billing-b2-b5`)
- **Core-érintő változás, a Billing PR-jában, külön commitokban** (`feat(core): add the tenant access mode contract…`, `fix(core): gate the read-only enforcement…`). Az Architekt-hatáskör miatt a Billing PR leírásának „Szerződésváltozás” szakasza is tartalmazza.
- Készült (kizárólag bővítés): `Contracts\Tenancy\TenantAccess` / `TenantAccessMode` / `TenantOwners`, `Events\TenantAccessModeChanged` (audit `tenant.access_mode.changed`), `core_tenant_access_modes` tábla, `TenantAccessManager`, `RoleBasedTenantOwners`; a `tenant` middleware csak olvasható módban tiltja az állapotváltoztató kérést (403 `billing_read_only` / Inertia toast), engedőlista: biztonságos metódusok, `billing.*`, `core.tenants.*`, `core.notifications.*`, `logout`. Az érvényesítés a `billing.enforcement` flag mögött van (alapból ki).
- Kipróbálva (Docker, helyben): `Tests\Tenancy\TenantAccessTest` (6 teszt: mód és audit, olvasás engedett és írás tiltott, engedőlista, flag ki/be, más bérlő érintetlen, Tulajdonosok listája) és `TenantSelectionTest` zöld; PHPStan a Core-ra tiszta.
- Nincs kipróbálva: a POS offline szinkron 72 órás kivétele (nincs offline szinkron végpont); a teljes Core tesztkészlet helyben (a `CI Gate` futtatja).

### 2026-12-05, Claude, `Contracts\Import` (Import I1, `feat/import-i1-customers-csv`)
- Készült: a Core `Contracts\Import` névtér (`ImportTarget`, `ImportField`, `ImportFieldType`, `ImportOption`, `ImportRecord`, `ImportContext`, `ImportPlan`, `ImportResult`, `ImportIssue`, `ImportMode`, `ImportAction`, `ImportOutcome`, `ImportSeverity`); a célmodulok `core.import.targets` taggel regisztrálnak. Kizárólag bővítés, visszafelé kompatibilis; nincs új tábla vagy migráció.
- Kipróbálva: `ImportContractTest` (értékobjektumok, a regisztrált célpontok szerződés-ellenőrzése); az Import modul tesztjei a szerződésen át.
- Nincs kipróbálva: a `GitHub CI Gate`; a szerződés több célpontos használata (csak a `customers` van).
- Következő: D16 (a `CsvCell` Core-ba költöztetése, Architekt).

### 2026-12-05, Claude, Core UI második szelet: audit-megjelenítő, értesítési központ, jogosultság-mátrix (`feat/core-ui-slice-2`)
- Kiindulás: `main` (a #89 után). Egy PR, három felület; új tábla és migráció nincs. Előzetes ellenőrzés: az egyedi szerepkör szerkesztő (létrehozás, szerkesztés, törlés, `core.custom-roles` kapu) a #89-ben már elkészült a `Roles.vue`-ban, ezért a 3. pont a jogosultság-mátrix kijelölőre és a beépített szerepkörök olvasható mátrixára korlátozódik, a szerkesztő háttere (`CustomRoleService`) nem változott.
- Készült:
  - Audit-megjelenítő: `GET /app/audit` (`core.audit.index`, `core/AuditLog.vue`, `core.audit-log` flag, `Gate::authorize('core.audit.view')`). **Az „audit-olvasási jog” nem létezett**, ezért új `core.audit.view` jogosultság (alapból csak Tulajdonos; `docs/permissions.md`, `core::permissions` címkék, mátrix-teszt). Új additív `Contracts\Audit\AuditLogReader` (`search`, `actions`), `AuditFilter`, `AuditPage`; az `AuditLogger` valósítja meg, az `AuditLog` szerződés változatlan. Szűrők: művelet, végrehajtó, nap (a bérlő időzónájában), 25/oldal lapozás („van-e következő” jelzéssel, összesítés nélkül). A bérlő a `TenantContext`-ből jön; platformszintű és idegen bérlői sor nem látszik. Személyes adat: az `AuditEntryPresenter` engedélyezőlistából ad részleteket (a vevő- és vevőnév, `email_hash`, `actor` szöveg, `reason`, `reference` stb. nem), IP és user agent nincs a válaszban, a végrehajtó neve csak a bérlő tagjánál látszik; export nincs.
  - Értesítési központ: `/app/notifications` (`core/Notifications.vue`, `core.notifications` flag): lista (összes/olvasatlan, 20/oldal), `PATCH …/{uuid}/read`, `POST …/read-all`; csak a belépett felhasználó saját, aktuális bérlőbeli értesítései (idegen azonosító 404). Új additív `Contracts\Notifications\NotificationInbox`, `NotificationItem`, `NotificationPage`, `DatabaseNotificationInbox`. Csengő (`NotificationBell`) a fejlécben és az Inertia `unreadNotifications` megosztott prop (lusta, flag nélkül 0). A `data.url` csak belső útvonal lehet. A `TenantWelcomeNotification` szövege Vendolum névre változott (a régi tárolt sorok nem íródnak át).
  - Jogosultság-mátrix: `PermissionMatrix.vue` (csoportonkénti kijelölés/törlés, számláló, csak olvasható mód a beépített és a nem szerkesztett egyedi szerepköröknek), `Roles.vue` ezt használja; új `core::roles.matrix.*` szövegek.
  - Menü: „Tevékenységnapló” (flag + jogosultság szerint); hu és en fordítás (`core::audit`, bővített `core::notifications`, `core::roles`).
- Szerződésváltozás: Core, kizárólag bővítés, visszafelé kompatibilis: új jogosultság `core.audit.view`; új feature flagek `core.audit-log`, `core.notifications` (alapból ki); új szerződések `AuditLogReader` (+ `AuditFilter`, `AuditPage`) és `NotificationInbox` (+ `NotificationItem`, `NotificationPage`); új útvonalak `core.audit.index`, `core.notifications.{index,read,read-all}`; új Inertia megosztott prop `unreadNotifications`. Nincs tábla-, migráció-, throttle- vagy más szerződés-változás; NAV hívás nem történt.
- Kipróbálva (helyben, Dockerben, időkorláttal):
  - Célzott PHPUnit: `AuditLogPageTest` (11 teszt: sorrend és névfeloldás, szűrők művelet/végrehajtó/bérlői időzónás nap, lapozás, idegen bérlő és platformszintű sor nem látszik, tárolt személyes adat/IP/user agent/e-mail-hash nem kerül a válaszba, tag nélküli aktor neve nem látszik, jogosultság: Vezető/Pénztáros/Könyvelő tiltott, egyedi szerepkörrel engedett, flag ki: 404, érvénytelen szűrő 422, nincs export-végpont), `NotificationCenterPageTest` (10 teszt: csak saját és csak aktuális bérlő, szűrő és lapozás, olvasottnak jelölés csak a tulajdonosnak, idegen bérlő 404, mind olvasott hatóköre, a csengő-számláló, kontextus nélkül üres, belső útvonal-szűrés, Vendolum szöveg, flag ki), `MembersAndRolesPagesTest` (új mátrix-teszt: rendszerszerep nem módosítható/törölhető az oldalról), `PermissionMatrixTest` (a `core.audit.view` cellái), `CustomRoleTest`, `AuditTenantActivityTest`, `AuditIsolationTest`, `NotificationCenterTest`, `FeatureFlagCommandsTest`: 193 teszt zöld, egy (a régi `FountainTrade` üdvözlő szöveg elvárása) javítva és újrafuttatva.
  - Helyi CI lépések: Pint tiszta; `ci static` (PHPStan + phpat) zöld a PHPStan-javítások után; `ci lint` (Pint, `composer audit`, `ft:i18n:check`, AGENTS.md méret) zöld a dinamikus kulcsok javítása után (a `t()` hívásnak a sablon-kulcsot közvetlenül kell tartalmaznia, különben a nem használt kulcs ellenőrzés elbukik); `vite build` (Wayfinder útvonalak generálva) lefutott, `vp check --fix` után a formázás és a lint tiszta, `vue-tsc --noEmit` tiszta.
- Nincs kipróbálva: a teljes tesztkészlet helyben (a GitHub `CI Gate` futtatja); a `compat` lépés (worktree); böngészőben egyik új oldal (audit, értesítések, csengő, mátrix) sem lett végigkattintva, ezért a megjelenés, a 390 px-es nézet és a szűrők/lapozás kattintásos működése nem igazolt (a szerveroldal és a típus-/build-ellenőrzés igen); a `core.audit-log` és `core.notifications` flag éles bekapcsolása; az `e-mail` csatorna és az értesítés törlése nincs.
- Következő: böngészős végigjátszás a két új oldalra és a mátrixra (Tulajdonos és egyedi „Auditor” szerepkör), utána a két flag bekapcsolása (Zsolt döntése); az audit tárgy szerinti szűrése; az admin/platform audit nézet a 2.3 Admin modulban; az értesítések beállításai (csatornák) és törlése.

### 2026-12-05, Claude, Core UI első szelet: csapattagok, szerepkörök, bérlőprofil és időzóna (`feat/core-members-roles-profile-ui`)
- Kiindulás: `main` (a #86 utáni állapot). A meglévő szolgáltatásokra és jogosultságokra épül; új tábla és migráció nincs. A meghívó-felület (`core.invitations`) érintetlen, csak egy hivatkozás mutat rá a Csapat oldalról.
- Készült:
  - Csapattagok (`/app/members`, `core/Members.vue`): lista szerepkör-címkékkel, szerepkör módosítása, eltávolítás, tulajdonjog átadása (jelszó-megerősítéssel, `password.confirm`). A vezérlő JSON-t ad, ha nem Inertia a kérés (a JSON additívan bővült: a `/app/roles` válaszában új `label` és `members_count` mező, a `/app/members` JSON-ja változatlan; a meglévő mezők és kulcsok nem változtak), egyébként oldalt vagy visszairányítást és toastot.
  - Szerepkörök (`/app/roles`, `core/Roles.vue`): beépített és egyedi szerepkörök, jogosultságok csoportosítva (`core::permissions.*` címkék, `PermissionPresenter`), egyedi szerepkör létrehozása/szerkesztése/törlése.
  - Egyedi szerepkör kapuzása: a `CustomRoleService` az Entitlements `core.custom-roles` képességét ellenőrzi (`create`, `update`; a törlés nem kapuzott). Indok: a `canUseFeature` bérlőnként, regisztrációkori csomag-hozzárendelés nélkül is működik (az Admin Prémium/Barát csomagot rendelhet), ezért a szerkesztő elkészült; csomag nélküli bérlőnél zárolt értesítés látszik, és a szerver is 403-at ad (`RoleAssignmentException::customRolesNotEntitled()`).
  - Bérlőprofil és időzóna (`/app/settings/tenant`, `core/TenantSettings.vue`): általános beállítások (név, nyelv) és profil (rövid név, kapcsolattartó, számla-értesítő e-mail, fizetési mód és határidő, időzóna). Új végpont: `PATCH /app/settings/tenant/profile` (`core.tenant-settings.profile.update`), `UpdateTenantProfileRequest` (az időzóna `TenantTimezone::isValid()`-dal), `TenantProfileService`.
  - Audit (a #81 mintája): új `TenantProfileUpdated` esemény → `tenant.profile.updated` (`RecordAuditEvent`); a naplóba csak a módosított mezők nevei kerülnek, az értékek közül csak az időzóna régi/új értéke (személyes adat és titok nincs).
  - Oldalsáv: Csapat, Szerepkörök, Munkaterület menüpontok (feature + jogosultság szerint). hu és en fordítás (`members`, `permissions`, `roles`, `tenant-settings`), minden aktív jogosultságnak van címkéje (teszt).
- Szerződésváltozás: Core, kizárólag bővítés, visszafelé kompatibilis: új `Events\TenantProfileUpdated`; új `PATCH /app/settings/tenant/profile`; a `CustomRoleService` új `Entitlements` függőséget és `isEntitled()`-et kapott (a `create`/`update` csomag nélkül 403); `RoleAssignmentException::customRolesNotEntitled()`. A tagok/szerepkörök/beállítások JSON-válaszai változatlanok (Inertia nélkül). Nincs tábla-, migráció- vagy throttle-változás; a Pos napi zárás határa nem változott; NAV hívás nem történt.
- QA-javítások (PR #89 független QA, alacsony súly): (a) `TenantRoleManager::changeRole()` és `removeMember()` önvédelmi őrzés (`RoleAssignmentException::selfManagement()`, 422, `core::roles.errors.self_management`); az utolsó tulajdonos védelme (`last_owner`) előbb érvényesül; a „tulajdonos lelépése másik tulajdonos mellett” teszt átíródott (most másik tulajdonos fokozza le), új teszt a saját módosítás/eltávolítás tiltására; (b) a `/app/roles` JSON additívan bővült (`label`, `members_count`), a napló és a CHANGELOG szövege ennek megfelelően javítva; (c) `Members.vue`: a meghívó-hivatkozás csak a `core.invitations` flag mellett látszik (`invitationsEnabled` prop, teszttel). Kipróbálva: `RoleAssignmentTest`, `MembersAndRolesPagesTest`, `TenantInvitationTest` (53 zöld), Core Authorization + Audit (145 zöld), helyi `ci lint` (i18n, AGENTS-méret), `ci static`, `ci frontend` zöld.
- Kipróbálva:
  - Helyi `ci lint`, `ci static` (PHPStan + phpat), `ci frontend` (vite build, `vp check`, `vue-tsc`) zöld; `ft:i18n:check` és `scripts/check-agents-size.sh` rendben.
  - Célzott Core PHPUnit: Authorization, Audit és a két új teszt (`MembersAndRolesPagesTest`, `TenantProfileSettingsTest`: oldal-propok, jogosultság, bérlői elkülönítés, audit tartalom, érvénytelen időzónák, csomagonkénti kapuzás, tulajdonjog-átadás jelszóval, címkelefedettség).
  - Böngésző (helyi stack, demo bérlő, tulajdonos fiók): a három oldal betöltődik, a menüpontok látszanak; szerepkörváltás (pénztáros → vezető) működik; tulajdonjog-átadás rossz jelszóra inline hibát ad, jó jelszóval átadja; a Szerepkörök oldalon a zárolt egyedi szerepkör-értesítés és a magyar jogosultság-címkék látszanak; az időzóna mentése (Budapest → London) az adatbázisban és a `tenant.profile.updated` audit sorban is megjelent; 390 px szélességen nincs vízszintes görgetés.
  - A böngészős próba hibát talált és javítottunk: a jelszó-megerősítés 422-je nem dob kivételt (`useHttp`), ezért rossz jelszónál a kód tovább ment az átadásra, és a megerősítő oldalra irányított; most a `hasErrors` vizsgálat megáll és kiírja a hibát.
- Nincs kipróbálva: a teljes tesztkészlet helyben (a GitHub `CI Gate` futtatja); a `compat` lépés (worktree); böngészőben: vezető (csak olvasás) és pénztáros (tiltott) szerepkör, az egyedi szerepkör szerkesztő Prémium csomaggal, tag eltávolítása, a profil validációs hibái az űrlapon (ezeket PHPUnit fedi); a feature flagek éles bekapcsolása.
- Következő: audit-olvasó felület; értesítési központ; a számlázási adatok (jogi név, adószám, cím) módosítása; regisztrációkori alapértelmezett csomag (ezzel az egyedi szerepkör szerkesztő csomag nélkül is eldönthető); a `core.members`, `core.tenant-settings` flagek bekapcsolásáról a tulajdonos dönt.

### 2026-12-05, Claude, bérlői időzóna szerződés (`feat/tenant-timezone-contract`)
- Készült: `Contracts\Tenancy\TenantTimezone` (`current()`, `forTenant()`, `isValid()`, `DEFAULT`) és `Tenancy\ProfileTenantTimezone`, `CoreServiceProvider` `scoped` kötés (a singleton a `TenantContext` első, scoped példányát fogta volna be, így queue workerben/Octane-ban a következő job a régi bérlő időzónáját olvasta volna; a bérlőfüggetlen azonosítólista statikus gyorsítótár). A meglévő `core_tenant_profiles.timezone` oszlopot használja (a regisztráció tölti: kért érték vagy az ország `default_timezone` értéke); új oszlop, migráció, beállításkulcs nincs. Hiányzó profil, érvénytelen (nem a `DateTimeZone::ALL` listában szereplő, kis-nagybetű-érzékeny) érték vagy bérlő-kontextus nélkül `Europe/Budapest`; kivételt nem dob. Teszt a worker-reset utáni bérlőváltásra: `test_a_scoped_context_reset_between_jobs_never_leaks_the_previous_tenant_timezone`.
- Szerződésváltozás (Architekt-hatáskör, a megrendelő jóváhagyta): új szerződés, kizárólag bővítés; a `PhpIntlFormatter` nem változott (a `timezone` paramétere megvolt), alapértelmezése továbbra is `app.timezone`.
- Kipróbálva: `TenantTimezoneTest` (érvényes, hiányzó profil, érvénytelen érték ötféle alakban, kontextus nélkül, `isValid` esetek, két bérlő két időzónával, Budapest nyári/téli idő és az átállások: március 29. 01:00 UTC és október 25. 01:00 UTC, a magyar újév UTC-ben még december 31.).
- Nincs kipróbálva: böngészőben; az időzóna módosítása (nincs végpont/felület); nem Budapest időzónájú bérlő regisztráció utáni teljes folyamata a felületen.
- Következő: a bérlőprofil módosító végpontja és felülete az időzóna szerkesztésével (`isValid()` validáció, audit); a további modulok (Cash, Reports, ReceiptData) időpont-megjelenítése is ezt használhatja.

### 2026-12-05, Claude, meghívó újraküldés és visszavonás naplózása (`feat/audit-invitations-nav-credentials`)
- Készült: a meglévő audit mechanizmusra (`AuditLog`, `RecordAuditEvent`) kötve: új `Events\TenantInvitationResent` esemény és `tenant.invitation.resent` naplóbejegyzés (a lecserélt meghívók azonosítói + az új azonosító, aktor, bérlő, idő); a `TenantInvitationService::create()` a lecserélt, el nem fogadott meghívók azonosítóit a törlés előtt összegyűjti, és csak akkor ad ki `Resent` eseményt, ha volt lecserélt. A `Created`/`Resent`/`Revoked` kontextus `email_hash`-t (SHA-256) kapott; a token és a nyers e-mail nem kerül a naplóba. A létrehozás és a visszavonás eseménye már korábban is naplózódott, de a visszavonás auditsorára nem volt teszt. QA-javítás: az események a levélküldés előtt mennek ki (a meglévő viselkedés egyébként nem változik: a levélhiba továbbra is kivételként jelenik meg), így a már létrejött meghívó akkor is naplózódik, ha a levél nem megy el.
- Szerződésváltozás: új közös esemény `Events\TenantInvitationResent`; `TenantInvitationCreated` és `TenantInvitationRevoked` opcionális, utolsó `emailHash` paramétert kapott (visszafelé kompatibilis); `TenantInvitation::hashEmail()`. Nincs új tábla, migráció vagy beállításkulcs.
- Kipróbálva: `AuditTenantActivityTest` (újraküldés, visszavonás, bérlői elkülönítés, token és e-mail nincs a naplótáblában és a log fájlban sem, levélhiba esetén is van `created` sor), `TenantInvitationTest`.
- Nincs kipróbálva: böngészőben nem; audit-olvasó felület nincs (a napló írása kész).

### 2026-12-02, Codex, VAT treatment katalógus
- Készült: VatTreatment, expand migráció ismert kódok backfilljével, explicit ország+kód seeder mapping és unknown kód teszt.
- Kipróbálva: git diff --check sikeres; migrációs PHPUnit teszt még nem futott.
- Következő: Core célzott teszt és statikus ellenőrzés.

### 2026-12-02, Codex, ÁFA-kezelés static CI
- A PR CI Larastan-találatai alapján a számlasor előkészített tömb PHPDoc-ja kiegészült a `vat_treatment` kulccsal, és a kiállítási validáció az adatbázis stringet `VatTreatment` enumra alakítva hasonlítja. A migration teszt most a külső kulcs szülő országát is előkészíti.
- A fókuszált CI újrafuttatása még szükséges.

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
