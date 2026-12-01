# Customers modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Customers modulra vonatkozik.

## Felelős

- Ügynök: **Customers** (a terv 4. és 20. pontja). Ág: `feature/customers-<feladat>`, saját worktree-ben.
- A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata; a modul igényét a „Szerződés-igények” alatt jelzi.

## Cél

A vevőtörzs kezelése a számlázáshoz és az eladáshoz: vevő neve, típusa, számlázási alapadatai, elérhetőségei és címe. A vevő azonosítója és adatai más modulok (POS, Invoicing, Loyalty, Import) számára a `Contracts\CustomerDirectory` olvasási felületén érhetők el. A modul szándékosan nem tartalmaz adószám-lekérdezést, GDPR exportot/törlést, pontrendszert vagy POS-integrációt.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Vevőtörzs: `customers_customers` tábla (`tenant_id` idegen kulcs, `name`, `type`, `email`, `phone`, `tax_number`, `country_code`, `postal_code`, `city`, `address_line`, `notes`, `active`), `Models\Customer` a `BelongsToTenant` traittal.
- Vevőtípus: `Contracts\CustomerType` (`private_person`, `domestic_company`, `eu_company`, `third_country_company`), a modul `lang/{en,hu}/customers.php` felirataival. A tervek szerinti NAV `customerVatStatus` megfeleltetés a számlázási szelet feladata (magánszemély → `PRIVATE_PERSON`, belföldi cég → `DOMESTIC`, EU-s és EU-n kívüli cég → `OTHER`).
- Vevőkezelés: `/app/customers` alatt lista, keresés, létrehozás, módosítás és törlés (Inertia `customers/Index`); JSON-válasz is (`Accept: application/json`). A keresés a név, e-mail, telefon és város mezőkben keres.
- Ország: ISO 3166-1 alpha-2 kód, a Core `Contracts\Countries\CountryRepository` szerződésén ellenőrizve; a kliens kisbetűs kódot küldhet, a modul nagybetűsre normalizálja. A cím egy szabad szöveges sor (`address_line`), az irányítószám, a város és az ország külön mező.
- Jogosultság: `customers.view` és `customers.manage` (Tulajdonos, Vezető). A Pénztáros vevőhozzáférése a POS szeletével, a Könyvelő olvasási joga a számlázás/riportok szeletével jön.
- Jogosultsági mátrix: mindkét jogosultsággal a Tulajdonos és a Vezető listázhat és kezelhet; a Pénztáros és a Könyvelő egyik műveletet sem végezheti. A HTTP-mátrix teszt a `tests/Authorization/PermissionMatrixTest`.
- Audit: a létrehozás, módosítás és törlés `customers.customer.created` / `.updated` / `.deleted` bejegyzést ír a Core audit naplójába (`RecordCustomerAudit`). Az audit kontextus csak a vevő azonosítóját, nevét, típusát és az aktort tartalmazza; az e-mail, telefon és cím szándékosan nem kerül a naplóba (adatminimalizálás, a GDPR-szeletig).
- Törlés: `Services\CustomerDeletion` belépési pont, sorzárolással; a `CustomerDeleted` esemény `afterCommit`-tel a legfelső tranzakció sikeres commitja után megy ki, külső rollback esetén sem esemény, sem audit nem keletkezik.

## Modulterv (ez a szelet)

- **Benne van:** vevőtörzs CRUD, keresés, vevőtípus, számlázási alapadatok (adószám, ország, irsz., város, cím), elérhetőségek, megjegyzés, aktív jelző; olvasási szerződés; események; audit; en/hu felület; jogosultsági mátrix; bérlő-elkülönítés.
- **Nincs benne (későbbi szelet):** NAV adószám-lekérdezés és előtöltés, GDPR export és törlés, POS/Loyalty integráció és pontok, vevői értesítések, vevőimport (Import modul), cím országonkénti strukturált bontása (utcatípus/házszám), címjegyzék-duplikáció összevonása, soft delete és a hivatkozó modulok (eladás, számla) viselkedése.
- **Feature flag:** nincs, mert a funkció a Tulajdonos/Vezető számára teljes, nem félkész (a Catalog 3.1 döntésével egyezően). Ha a tulajdonos fokozatos bevezetést kér, a `customers.master-data` flag és a Core globális flaglistáját ellenőrző teszt frissítése az Architekt ágán megy.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek egy vevője | A felhasználója listáz | a lista nem tartalmazza B vevőjét | Teszt (`CustomerTenantIsolationTest`) |
| 2 | ugyanez | A felhasználója módosítja vagy törli B vevőjét | 404, és B vevője változatlan | Teszt (`CustomerTenantIsolationTest`) |
| 3 | A felhasználója belépve | létrehoz egy vevőt `tenant_id = B` értékkel a kérésben | a vevő A-hoz tartozik | Teszt (`CustomerManagementTest`) |
| 4 | nincs belépve | megnyitja a `/app/customers` oldalt | átirányítás a belépésre | Teszt (`CustomerManagementTest`) |
| 5 | Vezető, érvényes adatok | vevőt hoz létre kisbetűs országkóddal | a vevő mentődik, az országkód nagybetűs, auditbejegyzés készül | Teszt (`CustomerManagementTest`, `CustomerAuditTest`) |
| 6 | Pénztáros vagy Könyvelő | listázna vagy vevőt hozna létre | 403, nem keletkezik vevő | Teszt (`CustomerManagementTest`, `PermissionMatrixTest`) |
| 7 | Tulajdonos vagy Vezető | listáz és kezel | 2xx | Teszt (`PermissionMatrixTest`) |
| 8 | Vezető | hiányzó névvel, ismeretlen típussal, érvénytelen e-maillel vagy ismeretlen országkóddal küld | 422 a megfelelő mezőn, nem keletkezik vevő | Teszt (`CustomerManagementTest`) |
| 9 | három vevő a bérlőben | a lista `q` paraméterrel keres | csak az egyező vevők jönnek vissza | Teszt (`CustomerManagementTest`) |
| 10 | Vezető töröl egy vevőt | a kérés lefut | a sor törlődik, `CustomerDeleted` esemény és `customers.customer.deleted` audit készül | Teszt (`CustomerDeletionEventTest`) |
| 11 | külső tranzakció | a törlés után rollback történik | nincs esemény és audit, a vevő megmarad | Teszt (`CustomerDeletionEventTest`) |
| 12 | A bérlő kontextusában a szerződés | `find`/`search` hívás | csak A vevőit adja vissza | Teszt (`CustomerDirectoryContractTest`) |
| 13 | nincs bérlő-kontextus | a szerződést hívja a kód | `MissingTenantContext` kivétel | Teszt (`CustomerDirectoryContractTest`) |
| 14 | magyar és angol felület | a felület megnyílik | minden szöveg a saját nyelvén, hiányzó kulcs nélkül | CI (`ft:i18n:check`), Review |
| 15 | Vezető a böngészőben | végigmegy a lista → létrehozás → szerkesztés → keresés → törlés folyamaton | minden lépés sikeres, a toast megjelenik, a keresőkifejezés a törlés után is megmarad | Kézi (böngészős próba, 2026-11-30) |

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\CustomerDirectory`: `find(int|string $id): ?CustomerData`, `search(string $term, int $limit = 20): list<CustomerData>`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`. Az üres keresőkifejezés üres listát ad, a `limit` 1 és 100 közé szorítva.
- `Contracts\CustomerData`: `id`, `tenantId`, `name`, `type`, `email`, `phone`, `taxNumber`, `countryCode`, `postalCode`, `city`, `addressLine`, `notes`, `active`.
- `Contracts\CustomerType`: `PrivatePerson`, `DomesticCompany`, `EuCompany`, `ThirdCountryCompany`; `isCompany()`, `label()` a fordítási kulcsot oldja fel.

## Kiadott események

- `Events\CustomerCreated`, `Events\CustomerUpdated`, `Events\CustomerDeleted` (`tenantId`, `customerId`, `name`, `type`, `actorId`, `occurredAt`, `toAuditContext()`): a vevő létrehozásakor, módosításakor és törlésekor.

## Figyelt események

- A saját vevőeseményeit a `RecordCustomerAudit` figyeli, és a `Contracts\Audit\AuditLog` szerződésen át a Core audit naplójába ír. Más modul eseményét a modul egyelőre nem figyeli.

## Beállításkulcsok

- Nincs modul-szintű beállítás.

## Táblák

- Előtag: `customers_`.
- `customers_customers` (`id`, `tenant_id` FK → `tenants` cascade, `name`, `type`, `email` nullable, `phone` nullable, `tax_number` nullable, `country_code` nullable (2), `postal_code` nullable (16), `city` nullable (120), `address_line` nullable, `notes` nullable, `active` alapból igaz, időbélyegek; index: `tenant_id` + `name`, `tenant_id` + `email`).
- A tábla neve szándékosan `customers_customers`: a modul előtagja `customers_`, az entitás neve `customers`; így a tábla egyértelműen a modulhoz tartozik, és nem ütközik a későbbi `Loyalty`, `POS` vagy `Invoicing` táblákkal.
- Az e-mail nem egyedi: ugyanaz az e-mail cím több vevőnél és több bérlőnél is szerepelhet (pl. közös pénzügyi kontakt). A duplikáció kezelése nyitott feladat.

## Jogosultsági mátrix

| Művelet | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| vevők listázása (`customers.view`) | szabad | szabad | tilos | tilos |
| vevő létrehozása/módosítása/törlése (`customers.manage`) | szabad | szabad | tilos | tilos |

## Nyitott feladatok

- NAV adószám-lekérdezés és vevő-előtöltés; a `tax_number` formátumának országonkénti validációja (`core_countries.tax_id_format`). A céges vevő adószáma ebben a szeletben nem kötelező; a kötelezővé tétel és a formátum a számlázási szelet döntése.
- GDPR export és törlés, valamint annak eldöntése, hogy az audit napló vevőnevet tartalmazó sorai hogyan viszonyulnak a törlési kéréshez.
- POS/Loyalty integráció (vevő kiválasztása a kasszán, pontok, vásárlási előzmény), ehhez írási szerződés vagy esemény-alapú szinkron.
- Vevői értesítések (e-mail/SMS sablonok, születésnap, visszahívás) a 8a. szakaszban.
- Vevőimport (CSV/XLS/XLSX) az Import modulban; ehhez a modulnak írási felület kell (szerződés-igény).
- Cím országonkénti strukturált bontása (utcatípus, házszám) és irányítószám-kereső.
- Lapozás és nagy adathalmaz: a lista most a bérlő összes vevőjét betölti (a keresés szűkít); a lista és a szerződés `search` az inaktív vevőket is visszaadja, az aktívra szűrés a POS/értesítési szelet igénye.
- Soft delete és a hivatkozó modulok (eladás, számla) viselkedése; most a törlés végleges.
- Súgóoldal `en` és `hu` nyelven (DoD F5), a Core súgója után.

## Szerződés-igények

- **Architekt:** az Import modul vevő-létrehozásához és -frissítéséhez írási szerződés kell (a mostani `CustomerDirectory` csak olvas). Amíg nincs, az import nem tud a Customers modulon kívülről vevőt létrehozni.
- **Invoicing:** a vevő `CustomerType` → NAV `customerVatStatus` megfeleltetést a számlázási szeletben kell rögzíteni; ehhez nem kell új szerződés, a `CustomerData` tartalmazza a típust.

## Átadási napló

Újabb bejegyzés kerüljön legfelülre.

### 2026-12-01, Claude, QA-átnézés
- Készült: az audit `subject_type` `customers_customer`; a keresőszűrő a létrehozás/szerkesztés után is megmarad (Wayfinder query); a `q` 100 karakterre vágva; a dokumentáció pontosítva (nincs külön adatlap; a céges adószám nem kötelező; a lista/keresés inaktív vevőket is mutat).
- Kipróbálva: fókuszált Customers tesztek 46/157; teljes készlet 965/5183; Pint, PHPStan + phpat, `vp check`, `vue-tsc`, build; böngészős folyamat újra zöld.
- Nincs kipróbálva: a GitHub `CI Gate` a push után; angol nyelvű böngésző, nagy adathalmaz, éles telepítés.
- Következő: a frissített PR `CI Gate`-je és a review.

### 2026-11-30, Claude, vevőtörzs (első szelet)
- Készült: az új `fountaintrade/module-customers` path-csomag és `module.json`; `customers_customers` tábla; `Models\Customer` (`BelongsToTenant`); `Contracts\CustomerDirectory`, `CustomerData`, `CustomerType`; `CustomerCreated`/`Updated`/`Deleted` események és `RecordCustomerAudit`; `CustomerDeletion` (sorzárolás, commit utáni esemény); `/app/customers` Inertia oldal kereséssel és CRUD-dal; `customers.view`/`customers.manage`; `docs/permissions.md` `## customers`; en/hu fordítások; a gyökér `composer.json`, `autoload-dev` és modul-összesítő.
- Döntés: a tábla neve `customers_customers` (modul-előtag + entitás); a cím egy szabad szöveges sor, a strukturált bontás a számlázási szeleté; az e-mail nem egyedi; nincs feature flag, mert a funkció a Tulajdonos/Vezető számára teljes.
- Kipróbálva: fókuszált Customers tesztek, teljes helyi CI, MariaDB migrációs kör (fresh → rollback 1 → migrate), frontend build/check/types, böngészős végigjátszás (létrehozás, szerkesztés, keresés, törlés; a részletek a központi naplóban).
- Nincs kipróbálva: GitHub `CI Gate` a push után; angol nyelvű böngészős kör; nagy adathalmaz (nincs lapozás); valódi kék-zöld telepítés.
- Következő: a PR `CI Gate`-je és QA-review; utána a Customers következő szeletei (NAV adószám, GDPR, POS/Loyalty) és az Inventory.
