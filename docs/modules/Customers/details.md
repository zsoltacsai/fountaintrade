# Customers modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Customers/AGENTS.md`](../../../modules/Customers/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- Vevőtörzs: `customers_customers` tábla (`tenant_id` idegen kulcs, `name`, `type`, `email`, `phone`, `tax_number`, `country_code`, `postal_code`, `city`, `address_line`, `notes`, `active`, `anonymized_at`), `Models\Customer` a `BelongsToTenant` traittal.
- Vevőtípus: `Contracts\CustomerType` (`private_person`, `domestic_company`, `eu_company`, `third_country_company`), a modul `lang/{en,hu}/customers.php` felirataival. A tervek szerinti NAV `customerVatStatus` megfeleltetés a számlázási szelet feladata (magánszemély → `PRIVATE_PERSON`, belföldi cég → `DOMESTIC`, EU-s és EU-n kívüli cég → `OTHER`).
- Vevőkezelés: `/app/customers` alatt lista, keresés, létrehozás, módosítás és törlés (Inertia `customers/Index`); JSON-válasz is (`Accept: application/json`). A keresés a név, e-mail, telefon és város mezőkben keres. A lista szerveroldalon lapozott: alapból 50 sor oldalanként, a `per_page` paraméter 1 és 100 közé szorított (felső korlát: `CustomerController::MAX_PER_PAGE`); a válasz `pagination` objektuma (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`) írja le az oldalt, a tartományon kívüli `page` az utolsó oldalra irányít át. A mentés és a törlés utáni átirányítás megtartja a keresést és az oldalt.
- Modulkapu (K2): a `/app/customers` útvonalcsoport `entitlement:customers` mögött van (a csomag nélküli vagy a modult kikapcsoló bérlőnél 403); a `CustomerDirectory::search()` kikapcsolt modulnál üres listát ad (a POS vevőkeresője így üres), a `find()` változatlan, mert az adatalanyi folyamatoknak (Invoicing adatalanyi export és törlés) a modul állapotától függetlenül kell működniük. Az import a saját `TargetAccess` kapuján (`hasModule('import')` és `hasModule('customers')`, 403) megy át.
- Adószám (K4, egyediség és ellenőrző számjegy): a `tax_number` ASCII betűkből és számjegyekből áll (szóköz, nbsp és kötőjel nem számít), a kulcsa legfeljebb 32 karakter; belföldi cégnél (ország HU vagy üres) 8-1-2 alakú (11 számjegy) vagy a Core országadat `eu_vat_pattern` mintája (`HU` + 8 számjegy); EU-s cégnél a megadott ország `eu_vat_pattern`/`vat_pattern` mintája kötelező, ha az országadatban van. **A magyar törzsszám ellenőrző számjegye kötelező** (`Services\HungarianRegistryNumber`: a törzsszám első hét számjegye 9-7-3-1-9-7-3 súlyokkal, BCMath-tal összegezve, a nyolcadik számjegy `(10 − összeg mod 10) mod 10`): a belföldi cég 8-1-2 és `HU`+8 alakjára, valamint a magyar (`HU`) EU-s cég `HU`+8 alakjára; hibánál 422 `tax_number_check_digit`. A vizsgálat egy helyen él (`Services\CustomerTaxNumberValidator`), ugyanazt hívja az űrlap/API szabálya (`CustomerTaxNumberRule`), az import (`CustomerRules`) és a `CustomerWriter` belépési pontja (létrehozáskor és az adószám változásakor; a nem módosított, régi adószámot sem a szerkesztés, sem az import nem vizsgálja újra, hogy a régi sor más mezői szerkeszthetők maradjanak).
- **Egyedi adószám bérlőn belül:** ugyanaz az adószám-kulcs egy bérlőn belül csak egy vevőn szerepelhet (országelőtag-független egyeztetés továbbra sincs: `HU12345678` és `12345678-2-42` külön kulcs). A kikényszerítés adatbázis-szinten az új `tax_number_claim` oszlop `(tenant_id, tax_number_claim)` egyedi indexe (lásd Táblák); a `CustomerWriter` előbb ellenőriz, az index a verseny végső őre. Ütközésnél `TaxNumberAlreadyUsed`: JSON 409 (`reason: duplicate_tax_number`, `errors.tax_number`), űrlapnál az adószám mezőn hibaüzenet, az import a sort `key_conflict` (`tax_number`) hibával elutasítja, a visszavonás kihagyja (`key_conflict`). Törölt (a sor megszűnik) és anonimizált (a kulcs és a claim kiürül) vevő adószáma újra felhasználható.
- **Meglévő duplikátumok:** a `ft:customers:backfill-tax-number-claim` (a kulcs-backfill végén magától indul; `Backfill` sorfeladat) a legrégebbi vevőnek adja a claimet, a többi duplikált sor claim nélkül marad (nincs automatikus törlés vagy összevonás), a sorfeladat a bérlőnkénti csoportok számát a `customers.tax_number_duplicates` figyelmeztetésben naplózza. Jelentés: `ft:customers:report-tax-duplicates [--tenant=ID]` (bérlő, vevők száma, vevőazonosítók; adószám és név nélkül). A claim nélküli duplikált sor szerkeszthető, mentéskor a régi `warnings: ["duplicate_tax_number"]` figyelmeztetés jelzi, de új vevő az adószámmal nem hozható létre, és más vevő sem állítható rá. A régi kiadás által hagyott elavult claimet (módosított vagy anonimizált sor) a következő író és a sorfeladat felszabadítja.
- Bemenet (K6): a JSON-ban szám típusú érték (egész, vagy egész értékű lebegőpontos) szöveggé alakul; más nem szöveges érték (tömb, logikai) 422-t ad, nem némán `null`-t.
- Ország: ISO 3166-1 alpha-2 kód, a Core `Contracts\Countries\CountryRepository` szerződésén ellenőrizve; a kliens kisbetűs kódot küldhet, a modul nagybetűsre normalizálja. A cím egy szabad szöveges sor (`address_line`), az irányítószám, a város és az ország külön mező.
- Jogosultság: `customers.view` és `customers.manage` (Tulajdonos, Vezető). A Pénztáros vevőhozzáférése a POS szeletével, a Könyvelő olvasási joga a számlázás/riportok szeletével jön.
- Jogosultsági mátrix: mindkét jogosultsággal a Tulajdonos és a Vezető listázhat és kezelhet; a Pénztáros és a Könyvelő egyik műveletet sem végezheti. A HTTP-mátrix teszt a `tests/Authorization/PermissionMatrixTest`.
- Audit: a létrehozás, módosítás és törlés `customers.customer.created` / `.updated` / `.deleted` bejegyzést ír a Core audit naplójába (`RecordCustomerAudit`). Az audit kontextus a vevő azonosítóját, típusát és az aktort tartalmazza; a törlési bejegyzésben a vevő neve nincs benne (a létrehozás és módosítás sorai a nevet még hordozzák); az e-mail, telefon és cím szándékosan nem kerül a naplóba (adatminimalizálás, a GDPR-szeletig).
- Hozzáférési napló (7a. S5): a lista (`customers.index`) és a `CustomerDirectory::find`/`search` a Core `PersonalDataAccessLog`-ján át `privacy.access.viewed`/`.listed` bejegyzést ír (`subject_type = customers_customer`, cél `customer_management` vagy `customer_lookup`, rekordszám, adatkörök, `filtered`); név, e-mail vagy más érték soha nem kerül bele; üres találat nem naplózódik.
- Törlés: `Services\CustomerDeletion` belépési pont, sorzárolással; a `CustomerDeleted` esemény `afterCommit`-tel a legfelső tranzakció sikeres commitja után megy ki, külső rollback esetén sem esemény, sem audit nem keletkezik. A törlés a Core `ImportRevertGuards` őreit is megkérdezi (ugyanaz, mint az import-visszavonásnál; a Pos `SaleReferenceGuard` az `Sale.customer_id`-t, az Invoicing `InvoiceCustomerReferenceGuard` a számla `buyer_tax_number` mezőjét nézi a vevő adószámával): hivatkozott vevőre `CustomerReferenced`, a HTTP-út 409-et ad (`reason: referenced`, a Core adatigénylés oldalának hivatkozásával), a vevő és a hozzá kapcsolódó adatok változatlanok maradnak; az adatok az adatigénylés törlési lépésével anonimizálhatók.
- Anonimizálás jelzője: a `CustomerPersonalDataEraser` az `anonymized_at` mezőt is beállítja. Az anonimizált vevő nem szerkeszthető (`CustomerWriter::update` → `CustomerAnonymized`, HTTP 409 `anonymized`), a `CustomerDirectory::find()` null-t ad, a `search()` nem adja vissza (a POS így nem fogadja el új eladáshoz); a vevők listája jelzővel (`anonymized`) mutatja, szerkesztés nélkül. A meglévő, a jelző bevezetése előtt anonimizált sorok nem kapnak jelzőt (adatmásolás migrációban tilos; a pilot előtt ilyen éles sor nincs).
- Módosítás zára és verziója: a `CustomerWriter::update` a sort `lockForUpdate`-tel újraolvassa, és a zárolt soron ellenőrzi az anonimizálást és a verziót; az űrlap a kapott `updated_at` értéket visszaküldi, eltérésnél 409 `changed_meanwhile` (a mező elhagyható, ekkor nincs verzióellenőrzés).
- Cím űrlap (Fix-pakk A, 2026-12-16): a vevő űrlap a közös `components/AddressFields.vue` komponenst használja (ország, irányítószám, város, cím). Magyar irányítószám (4 számjegy) megadásakor a komponens a becsomagolt irányítószám→település adatból kitölti a várost, ha az üres vagy korábban automatikusan kitöltött érték; kézzel beírt várost soha nem ír felül. Ha több település tartozik egy irányítószámhoz, nem tölt ki semmit, hanem gombokkal felkínálja a lehetőségeket. Az új vevő országa a bérlő alapértelmezett országa (Core `TenantDefaultCountry`, megosztott `defaultCountry` prop). Az adatforrás és a licenc: [`docs/third-party-data.md`](../../third-party-data.md).
- A `CustomerDirectory::search()` a név, e-mail és telefon mellett az adószámra is keres (a nyers `tax_number` és a normalizált `tax_number_key` mezőben, legalább 3 karakteres kulcs esetén; a szóköz és kötőjel nem számít); a POS vevőkereső innen kapja a találatokat. A szerződés aláírása nem változott.

## Modulterv (ez a szelet)

- **Benne van:** vevőtörzs CRUD, keresés, vevőtípus, számlázási alapadatok (adószám, ország, irsz., város, cím), elérhetőségek, megjegyzés, aktív jelző; olvasási szerződés; események; audit; en/hu felület; jogosultsági mátrix; bérlő-elkülönítés.
- **Nincs benne (későbbi szelet):** NAV adószám-lekérdezés és előtöltés, POS/Loyalty integráció és pontok, vevői értesítések, vevőimport (Import modul), cím országonkénti strukturált bontása (utcatípus/házszám), címjegyzék-duplikáció összevonása, soft delete és a hivatkozó modulok (eladás, számla) viselkedése.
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

## Import: visszavonás (I5)

- A `CustomerImportTarget::revert()` (I5): a létrehozott ügyfelet a `CustomerDeletion`-nel törli, ha a rekord azóta nem változott (ujjlenyomat) és az `ImportRevertGuard`-ok szerint nincs rá hivatkozás (Pos: `SaleReferenceGuard`, `Sale.customer_id`); a módosítottnál a módosult mezők korábbi értékét írja vissza (`key_conflict`, ha a visszaírt adószám vagy e-mail közben másé lett). Az `apply()` az `ImportChange`-et adja. Részletek: Import `details.md`.

## Nyilvános szerződések (`src/Contracts`)

- `Contracts\CustomerDirectory`: `find(int|string $id): ?CustomerData`, `search(string $term, int $limit = 20): list<CustomerData>`; mindig az aktuális bérlőre szűrve, bérlő-kontextus nélkül `MissingTenantContext`. Az üres keresőkifejezés üres listát ad, a `limit` 1 és 100 közé szorítva.
- `Contracts\CustomerData`: `id`, `tenantId`, `name`, `type`, `email`, `phone`, `taxNumber`, `countryCode`, `postalCode`, `city`, `addressLine`, `notes`, `active`.
- `Contracts\CustomerResolver` (SZ5): `findOrCreate(ExternalCustomer): CustomerResolution`; külső forrás (pl. webshop-csatorna) vevőjének keresése és létrehozása. Keresési sorrend: adószám-kulcs, majd az e-mail-cím (kisbetű-érzéketlen); az anonimizált vevő nem találat; két azonos e-mail-címes vevőnél `ambiguous_customer` (nem tippel). Találatnál nem jön létre másolat (`created = false`, hozzáférés-naplóval, `customer_resolve` céllal), különben `CustomerWriter` hoz létre vevőt, a `source` és `source_reference` jelöléssel. Jogosultság: bejelentkezett felhasználóval hívva `customers.manage` kell (különben `AuthorizationException`); felhasználó nélküli rendszer- és sor-kontextusban (a Channels hívása) a bérlő-kontextus (`MissingTenantContext`) és a `customers` modul jogosultsága (`module_not_entitled`) a feltétel. A bemenet hossz- és formátum-ellenőrzése az oszlopmérethez igazított (telefon 32, irányítószám 16, város 120, cím 255, adószám 32, országkód ISO-3166 alfa-2, nagybetűsítve, ismeretlen → `invalid_country`); az újonnan létrehozott vevő is bekerül a hozzáférési naplóba. Elutasítás: `ExternalCustomerRejected` (`invalid_name`, `invalid_email`, `invalid_phone`, `invalid_country`, `invalid_address`, `invalid_source`, `invalid_tax_number`, `invalid_customer`, `tax_number_conflict`, `ambiguous_customer`, `resolver_busy`, `module_not_entitled`). Az e-mail-címmel érkező kérések bérlőnként és e-mail-kivonatonként adatbázis-zárral (`GET_LOCK`, 10 mp) sorosítva futnak, így két egyidejű, azonos e-mail-című létrehozás nem hoz létre két vevőt; ha a zár nem szerezhető meg, `resolver_busy` az elutasítás.
- `Contracts\ExternalCustomer`, `Contracts\CustomerResolution`: a bemeneti és a kimeneti adat.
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
- `tax_number_key` (string(32), nullable; index `(tenant_id, tax_number_key)`): az adószám normalizált kulcsa (szóköz, nbsp, kötőjelek nélkül, nagybetűs). A `CustomerWriter` írja minden létrehozáskor és módosításkor; a migráció bővítő, a meglévő sorokat a `BackfillCustomerTaxNumberKey` sorfeladat (`ft:customers:backfill-tax-number-key`, a telepítés expand-lépése) tölti, a kulcs nélkül maradt sorokat az import a `CustomerTaxKeyRepair`-rel bérlőnként, lustán javítja. Az üres string azt jelzi, hogy a sor adószáma kulccsá nem alakítható (kitöltve, de nincs egyezés).
- `source` (string(24), nullable) és `source_reference` (string(64), nullable): a külső forrásból létrehozott vevő jelölése (bővítő migráció `2027_01_01_110000`, `INSTANT`); csak a `CustomerResolver` írja.
- `tax_number_claim` (string(32), nullable; egyedi index `customers_customers_tenant_tax_claim_unique` a `(tenant_id, tax_number_claim)` oszlopokon): a bérlőn belüli adószám-egyediség kikényszerítője. Csak a `CustomerWriter` írja (a nem üres `tax_number_key` értéke, egyébként `NULL`; a törlés, az anonimizálás és az adószám törlése `NULL`-ra állítja); a `NULL` értékek az indexben nem ütköznek. **Miért külön oszlop, nem a `tax_number_key` egyedi indexe:** az előző kiadás (`2.0.0-alpha.2`) a duplikált adószámot figyelmeztetéssel menti, és a visszalépéshez, valamint a kompatibilitási próbához az ő kódjának az új sémán is futnia kell; az ő kódja a claimet nem írja (`NULL`), így az index nem akadályozza. A bővítő migráció (`2026_12_16_100000`, `INSTANT` oszlop, `INPLACE` egyedi index) üres claimekkel indul, ezért a meglévő duplikátumok nem akadályozzák; a feltöltés és a duplikátumok kezelése a `BackfillCustomerTaxNumberClaim` sorfeladat, nem a migráció. Contract-lépés nincs (nem dobunk el semmit); ha a régi kiadás visszalépési határa már nem indokolja, a `tax_number_key` és a claim összevonása későbbi, külön döntés.
- Az e-mail nem egyedi: ugyanaz az e-mail cím több vevőnél és több bérlőnél is szerepelhet (pl. közös pénzügyi kontakt). A duplikáció kezelése nyitott feladat.

## Jogosultsági mátrix

| Művelet | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| vevők listázása (`customers.view`) | szabad | szabad | tilos | tilos |
| vevő létrehozása/módosítása/törlése (`customers.manage`) | szabad | szabad | tilos | tilos |
## Adatalanyi jogok (7a. S7)

- `Privacy\CustomerPersonalDataSource` (`customer` tárgy; hozzáférés/hordozhatóság: a vevő rekordja) és `Privacy\CustomerPersonalDataEraser` (anonimizálás: név `[anonymized #id]`, e-mail, telefon, adószám, cím, megjegyzés ürül, a vevő inaktív, a rekord és az azonosító marad; `priority()` 100, utolsóként fut, hogy az Invoicing még olvashassa az adószámot). A Core `PersonalDataSource::TAG` és `PersonalDataEraser::TAG` címkéjén regisztrálnak. A helyesbítés a meglévő szerkesztő űrlap; a kérelmet a Core `/app/privacy/requests` oldala tartja nyilván, a kérelmet a vevők oldalán sorban lehet felvenni.

- `Privacy\CustomerTenantData` (S8; `TenantPersonalDataSource` és `TenantDataEraser`, `priority()` 100): a munkaterület exportja a bérlő összes vevőjét tartalmazza; a munkaterület törlésekor minden vevő az S7 szabályai szerint anonimizálódik.

## Nyitott feladatok

- NAV adószám-lekérdezés és vevő-előtöltés; az országelőtag-független (`HU12345678` és `12345678-2-42`) kulcsegyeztetés tulajdonosi döntés. A céges vevő adószáma nem kötelező; a kötelezővé tétel a számlázási szelet döntése.
- Az audit napló régebbi, vevőnevet tartalmazó sorainak (`customers.customer.*`) viszonya a törlési kéréshez: az új sorok a vevő nevét már nem hordozzák, a régieket az S7 nem írja át, a megőrzésüket az S6 szabályai kezelik.
- Az `import_run_changes.before` (Import modul) a módosított vevő korábbi e-mail-címét, telefonszámát és címét a megőrzési idő végéig (90 nap) tartja; adatalanyi törlő nincs rá (az Import modul feladata).
- A `RecordCustomerAudit` minden hibát elnyel, és az esemény commit után megy ki, ezért auditsor-hiba esetén a változás napló nélkül marad (csak `audit.event_failed` hibasor jelzi); az atomi audit Core-szerződés kérdése.
- Import (A8, tulajdonosi döntés 2026-12-15): ha a sorban van adószám és e-mail, az adószámra nincs találat, de az e-mail pontosan egy adószám nélküli (üres vagy kulccsá nem alakítható adószámú) meglévő vevőé, az import azt a vevőt **frissíti** az adószámmal (a terv `Update`, a kulcs `tax:<kulcs>`), nem hoz létre újat; ugyanaz a sor másodszor már az adószám-találaton `Unchanged`. Több ilyen vevő `ambiguous_match` (`email`), az e-mail egy másik adószámú vevőé: új vevő jön létre, mint eddig (az e-mail nem egyedi).
- POS/Loyalty integráció (vevő kiválasztása a kasszán, pontok, vásárlási előzmény), ehhez írási szerződés vagy esemény-alapú szinkron.
- Vevői értesítések (e-mail/SMS sablonok, születésnap, visszahívás) a 8a. szakaszban.
- Vevőimport: a CSV (I1) kész ([`Import`](../Import/details.md)); az XLS/XLSX az I2 szelet. A normalizált kulcs a `tax_number_key` (lásd Táblák); az e-mail- és adószám-kulcs egyezése bájtpontos: az `(tenant_id, email)` indexen az egyenlőségi keresés után `BINARY` összehasonlítás szűr (a `utf8mb4_unicode_ci` rendezés ékezet-érzéketlen, ezért a `józsef@…` és a `jozsef@…` két külön vevő); az e-mail tárolt értéke kisbetűsített, így a kis- és nagybetűs írásmód továbbra is egyezik. Ugyanez a `conflicts()` és a kulcsütközés-vizsgálat ágán; a `CustomerIntegrityTest` MariaDB-n igazolja.
- Cím országonkénti strukturált bontása (utcatípus, házszám). Az irányítószám→település kitöltés csak Magyarországra van (más ország adata nincs becsomagolva).
- Nagy adathalmaz: a lista lapozott, de a számolás (`total`) minden kérésnél lekérdezés; a lista és a szerződés `search` az inaktív vevőket is visszaadja, az aktívra szűrés a POS/értesítési szelet igénye.
- Soft delete és a hivatkozó modulok (eladás, számla) viselkedése; most a törlés végleges, hivatkozott vevőnél pedig tiltott (409), az adatok anonimizálással kezelhetők.
- Súgóoldal `en` és `hu` nyelven (DoD F5), a Core súgója után.
