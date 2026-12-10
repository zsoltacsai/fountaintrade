---
name: ft-permissions
description: "FountainTrade: szerepkörök és jogosultságok (1.3, Core, spatie/laravel-permission csapat-módban, csapat = bérlő). Jogosultság deklarálása a module.json permissions kulcsában, alapkiosztás a rendszer-szerepkörökre, ft:permissions:sync (expand) és ft:permissions:prune (contract, unused_since), ellenőrzés Gate-tel és Policy-vel, TenantPermissions szerződés, egyedi szerepkör, utolsó tulajdonos, tulajdonosi 2FA, Inertia auth.permissions és menü, RoleAssigned/RoleRevoked, a docs/permissions.md mátrix és a tesztje, tiltások. Használd minden új jogosultság, Policy, védett útvonal, menüpont vagy szerepkör-változás előtt."
---

# Szerepkörök és jogosultságok

A forrás a terv 4. pontja, a mátrix a [`docs/permissions.md`](../../../docs/permissions.md). A kód: `modules/Core/src/Authorization`, a nyilvános felület: `FountainTrade\Core\Contracts\Authorization` (`TenantPermissions`, `SystemRole`, `PlatformAdministration`) és a `FountainTrade\Core\Events\{RoleAssigned, RoleRevoked}`.

## Modell

- **Rendszer-szerepkörök** (`SystemRole`): `owner` (Tulajdonos), `manager` (Vezető), `cashier` (Pénztáros), `accountant` (Könyvelő). Globálisak (`core_roles.tenant_id = NULL`), a jogosultságaikat a szinkronizálás adja; bérlő nem módosítja őket.
- **Egyedi szerepkör**: `core_roles.tenant_id` = a bérlő. Csak ott látszik és érvényes (`Role::visibleInCurrentTenant()`), legfeljebb a létrehozó jogosultságaival (`CustomRoleService`). A felülete később jön; a csomag-korlát (Prémium) az Entitlements-szel.
- **Kiosztás**: `core_model_has_roles` (`tenant_id`, `role_id`, felhasználó). Tagonként bérlőnként egy szerep; a `TenantRoleManager` cseréli. A jogosultság csak **aktív tagságnál** (`core_tenant_user.status = active`) és nem törölt bérlőnél él.
- **Csapat = bérlő**: a spatie `team_resolver`-e a `TenantContextTeamResolver`, amely mindig a `TenantContext` aktuális bérlőjét adja. A `setPermissionsTeamId()` más bérlőre `LogicException`; bérlőt váltani csak `ManagesTenantContext::runAs()`-szal lehet. Kérésből (űrlap, útvonal, fejléc) a bérlő soha nem jön.
- **Rendszergazda**: platform-szint, külön guard (`PlatformAdministration::GUARD = 'platform'`). Most a `NoPlatformAdministration` köti (senki); a felülete és a kötés a 2.3-ban (Admin modul). A bérlői jogosultságok rá nem vonatkoznak, és a Gate-ben sincs „mindent szabad” kivétel.

## Jogosultság deklarálása (modul)

A modul `module.json`-jában, a saját nevével kezdődő kulccsal (`<modul>.<erőforrás>.<művelet>`):

```json
"permissions": {
    "catalog.products.view": { "description": "List and open products.", "roles": ["manager", "cashier", "accountant"] },
    "catalog.products.manage": { "description": "Create, edit and delete products.", "roles": ["manager"] },
    "catalog.products.export": { "description": "Export the product list.", "roles": ["manager", "accountant"] }
}
```

- A régi listás alak (`["catalog.products.view"]`) is érvényes: akkor csak a tulajdonosé.
- A `roles` a rendszer-szerepkörök alapkiosztása. Az `owner` mindig minden jogosultságot megkap, ezért felsorolni hiba. A `accountant` csak `*.view` vagy `*.export` végű jogosultságot kaphat (csak olvasás és export). A hibás deklaráció `InvalidPermissionDeclaration` (az alkalmazás indulásakor a `CoreServiceProvider` ellenőrzi, így nem indul el, és a tesztek is elbuknak), a rossz formátum `InvalidModuleManifest` (az alkalmazás nem indul).
- Leírás angolul (belső). Felhasználói felirat később `core::permissions.*` kulccsal, a felülettel együtt.

## Szinkronizálás (telepítési lépés)

- `docker compose exec -T app php artisan ft:permissions:sync --no-interaction`: létrehozza a hiányzó jogosultságokat és rendszer-szerepköröket, és **hozzáadja** a deklarált alapkiosztást. Idempotens; nem töröl semmit, így a kék-zöld **expand** fázisával összefér (a régi szín az új jogosultságokat nem ismeri, nem is használja).
- A telepítő `ft:migrate` (expand) a migrációk után lefuttatja a `deploy.expand_commands` lépéseit; a Core ide veszi fel a szinkronizálást. A tesztséma (`Tests\TestCase`) is lefuttatja.
- **Megszüntetés (contract, két lépésben):** a már nem használt jogosultság a `module.json`-ban marad, `"unused_since": "<az első kiadás, amely már nem használja>"` jelöléssel. Jelölve a szinkronizálás nem hozza létre és nem osztja ki, a `TenantPermissions` nem ismeri, és kikerül a mátrixból. A `ft:permissions:prune` (a `ft:migrate --contract` lépése a `deploy.contract_commands`-ból, ugyanazzal a `--installed` és `--rollback-target` értékkel) csak azt a jelölt jogosultságot törli, amelyre a `ContractPolicy` (`release-manifest.json`, N+2 ablak, a visszalépési cél a jelölés utáni kiadás) `due`-t ad; a többit megtartja és kiírja (`kept: ...`). Jelöletlen, már nem deklarált jogosultságot soha nem töröl, csak jelez. A `--all` csak éles környezeten kívül fut, ablak nélkül. A törlés kaszkádban viszi a szerep-kiosztásokat; a deklarációt a törlés után, egy későbbi kiadásban lehet eltávolítani. Rendszer-szerep alapkiosztását a prune nem szűkíti: szűkítéshez új kulcs kell, a régit jelöld meg.

## Ellenőrzés

- Útvonal és vezérlő: `Gate::authorize('catalog.products.manage')` vagy `->middleware('can:catalog.products.manage')`. A Core `Gate::before` horga a deklarált kulcsokra igent vagy nemet mond (`TenantPermissions::allows`), más képességet a Policy-kre hagy.
- Modell-szintű döntés: Policy, amely a `TenantPermissions` szerződést kapja, és a jogosultság mellett a rekord bérlőjét is nézi (minta: `TenantInvitationPolicy`). A másik bérlő rekordja a `TenantScope` miatt 404.
- Kód, sorfeladat, parancs: `app(TenantPermissions::class)->allows($user, 'catalog.products.view')`, `permissionsFor($user)`, `rolesFor($user)`, `hasRole($user, SystemRole::Owner)`. Mindig az aktuális bérlőre; bérlő nélkül üres. Sorfeladatban a bérlőt a `TenantQueuePropagator` állítja be, parancsban `runAs()`/`forEachTenant()` (ugyanazon `User` példány bérlőnként helyes eredményt ad).
- Gyorsítótár: a felhasználó szerepeit és jogosultságait **nem** cache-eljük kérések között (kérésenként egy lekérdezés, a `TenantPermissionResolver` kérésen és sorfeladaton belül emlékszik, bérlő és felhasználó szerint, és minden változáskor ürül). A spatie katalógus-cache (`core:permissions:catalog:v1`, a közös Redisben, a két szín közös kulcsa) csak a jogosultság–szerep listát tartja; minden szerep- vagy jogosultságváltozás üríti, a sorfeladat-worker minden feladat előtt eldobja a memóriabeli másolatot. Ha a spatie főverzió vagy a cache-formátum változik, új kulcs kell (`v2`).

## Szerep-szabályok (a `TenantRoleManager` kikényszeríti)

- Szerepet csak az ad (meghívóval vagy tagkezeléssel), akinek a szerep **minden** jogosultsága megvan; az `owner` így nem adható.
- A meghívó elfogadásakor újra ellenőrzött: a meghívó még aktív tag, és a szerep minden jogosultsága még az övé; különben a meghívó érvénytelen (410, `core::invitations.errors.inviter_no_longer_allowed`).
- Tagot (szerepcsere, eltávolítás) csak az kezel, akinek a tag minden jogosultsága megvan; tulajdonost csak tulajdonos.
- Tulajdonos csak tulajdonosátadással lesz (`transferOwnership`, HTTP-n `POST /app/members/{id}/ownership`, jelszó-megerősítéssel); az átadó opcionálisan új szerepet kap.
- Az **utolsó aktív tulajdonos** nem távolítható el és nem fokozható le (a tranzakcióban zárolva: előbb a tulajdonosi kiosztások, aztán az érintett tagságok, minden tulajdonos-módosító műveletben ugyanebben a sorrendben). Önlefokozás és kilépés megengedett, ha marad tulajdonos.
- A tulajdonosnak **kötelező a 2FA** (`RequireTwoFactor`, a `web` csoportban; további szerepkörökre az env `TWO_FACTOR_REQUIRED_ROLES` terjeszti ki, a `TwoFactorRequirement` szerződésen át; részletek: `docs/security/two-factor.md`): megerősített TOTP nélkül csak a biztonsági oldal, a 2FA-beállítás, a jelszó-megerősítés, az e-mail-megerősítés, a nyelvváltás és a kilépés érhető el; HTML-kérés a `security.edit`-re irányít, JSON 403. A szabály a felhasználó **és a kiválasztott bérlő** tulajdonosi szerepéhez kötött (1.4): kiválasztott bérlő nélkül nem él, és a bérlőválasztó oldal (`core.tenants.index`) meg a váltás (`core.tenants.switch`) 2FA nélkül is elérhető, így a máshol nem tulajdonos felhasználó másik bérlőjében dolgozhat.

## Események és audit

- `RoleAssigned` és `RoleRevoked` (`tenantId`, `userId`, `role`, `systemRole`, `actorId`, `occurredAt`, `toAuditContext()`): minden kiosztáskor, cserekor, eltávolításkor, tulajdonosátadáskor és meghívó-elfogadáskor (ekkor az `actorId` a meghívó). Az 1.9 audit napló erre köt rá. Az egyedi szerepkör létrehozása és módosítása még nem ad eseményt (nyitott pont).

## Frontend és menü

- Az Inertia `auth.permissions` prop az aktuális bérlőbeli jogosultságok listája (más bérlőé soha).
- `usePermissions()`: `can('core.members.view')`, `visibleItems(items)`. A `NavItem` `permission` mezője a menüpontot a jogosultsághoz köti (a `NavMain` a flag és a jogosultság szerint is szűr).
- A felület elrejtése nem védelem; a szerveroldali ellenőrzés mindig kell.

## Mátrix és teszt (kötelező)

1. A jogosultság sora a [`docs/permissions.md`](../../../docs/permissions.md) modul-táblázatába (`| `kulcs` | ✓ | – | ... |`, oszlopok: owner, manager, cashier, accountant).
2. HTTP-próba a modul mátrix-tesztjében (minta: `modules/Core/tests/Authorization/PermissionMatrixTest`): minden cella 2xx (✓) vagy 403/404 (–). A Core teszt azt is ellenőrzi, hogy a dokumentum az összes deklarált jogosultságot tartalmazza, és az alapkiosztás egyezik a `module.json`-nal. A Core teszt azt is kikényszeríti, hogy minden modulnak, amely jogosultságot deklarál, legyen `## <modul>` szakasza a dokumentumban és `tests/Authorization/PermissionMatrixTest.php` fájlja; enélkül a Core tesztje elbukik.
3. Bérlő-elkülönítés: A-beli szerep B-ben semmit nem ad, B nem látja A egyedi szerepét (minta: `TenantPermissionIsolationTest`). Tesztsegéd: `FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles` (`memberWithRole`, `joinTenant`, `actAsTenant`; a tulajdonos 2FA-val jön létre).

## Tiltások

- Szerepet ne ossz a spatie `assignRole()`/`syncRoles()`/`givePermissionTo()` hívásával a felhasználón: a `TenantRoleManager` adja az eseményt, a szint- és tulajdonos-szabályt és a cache-ürítést. Közvetlen jogosultság (`core_model_has_permissions`) nem használt.
- Ne ellenőrizz szerepnevet (`hasRole('manager')`) üzleti döntéshez; jogosultságot ellenőrizz. Kivétel a tulajdonos-specifikus szabály (`SystemRole::Owner`).
- Ne vedd a bérlőt a kérésből, és ne hívd a `setPermissionsTeamId()`-t; `runAs()`.
- Ne adj a Könyvelőnek írási jogosultságot, és ne sorold fel az `owner`-t a `roles` alatt.
- Ne töröld a jogosultságot és ne vedd ki a `module.json`-ból, amíg nincs `unused_since` jelölése és a `ft:permissions:prune` nem törölte (a contract-szabály szerint).
- A feature flag kezelése platform-szintű, nem bérlői jogosultság.
