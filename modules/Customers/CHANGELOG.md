# Customers – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Customers/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Customers`.

## 2.2.0

- `CustomerResolver` szerződés: vevő keresése és létrehozása külső forrásból forrásjelöléssel (SZ5).

## 2.1.0

- A vevő űrlap közös címmezőkkel: magyar irányítószámból automatikus városkitöltés (több település esetén választással), az új vevő országa a bérlő alapértelmezett országa.
- A `CustomerDirectory::search()` az adószámra is keres.
- Javítás: a keresésben a `%`, `_` és `\` karakter szó szerinti (a lista és a `CustomerDirectory::search()` is); a `CustomerDirectory::find()` nem numerikus szöveges azonosítóra `null`-t ad.
- Javítás: a `customers.customer.created` és `.updated` audit kontextus nem tartalmazza a vevő nevét.
- Egyedi adószám bérlőn belül: új `tax_number_claim` oszlop és `(tenant_id, tax_number_claim)` egyedi index (bővítő migráció `2026_12_16_100000`; az előző kiadás kódja az új sémán is fut), a `CustomerWriter` ütközésnél `TaxNumberAlreadyUsed`-et dob (JSON 409 `duplicate_tax_number`, űrlapon mezőhiba, importnál `key_conflict`).
- A meglévő duplikátumok kezelése: `BackfillCustomerTaxNumberClaim` sorfeladat (a kulcs-backfill végén indul, `ft:customers:backfill-tax-number-claim`; a legrégebbi vevő kapja a claimet) és jelentés: `ft:customers:report-tax-duplicates`.
- A magyar törzsszám ellenőrző számjegye kötelező (űrlap, API, import és `CustomerWriter`); a nem módosított, régi adószám nem akadály a szerkesztésben.
- Import (A8): az adószám nélküli, e-mail alapján létező vevőt az import az adószámmal frissíti, nem hoz létre mellé újat.

## 2.0.1

- Javítás (Fable K2): a `CustomerDirectory` kötése `scoped`, így a bérlői környezetet tároló szolgáltatás nem marad meg a sorfeldolgozó kérései között.
- Javítás: a `/app/customers` útvonalcsoport `entitlement:customers` mögött van; a `CustomerDirectory::search()` kikapcsolt modulnál üres listát ad.
- Javítás: az adószám érvényesítése (ASCII, belföldi cégnél 8-1-2, EU-s cégnél a Core országminta), a duplikált adószám figyelmeztetéssel menthető; a túl hosszú kulcs már nem 500-as hiba.
- Javítás: a vevőlista szerveroldalon lapozott (alapból 50, legfeljebb 100 sor oldalanként), a `pagination` objektummal és oldalváltóval.
- Javítás: a JSON-ban szám típusú mezők szöveggé alakulnak, a nem szöveges érték 422-t ad, nem némán `null`-t.
- Javítás: a vevő kézi törlése megkérdezi a hivatkozás-őröket; hivatkozott vevőnél 409, a vevő megmarad; a törlési audit nem tartalmazza a nevet.
- Javítás: az import az e-mail- és adószám-kulcsot bájtpontosan egyezteti (az ékezet-érzéketlen rendezés nem von össze különböző vevőket), a terv, az alkalmazás és a visszavonás ütközésvizsgálata is.
- Új: `anonymized_at` jelző (bővítő migráció); az anonimizált vevő nem szerkeszthető, a `CustomerDirectory` nem adja vissza; a módosítás zárolt soron ellenőriz, és az űrlap verziót (`updated_at`) küld.

## 2.0.0

- Adatvédelmi alapok S8: `Privacy\CustomerTenantData` (bérlői export és a munkaterület törlésekor az összes vevő anonimizálása); a szolgáltató címkézi a Core `TenantPersonalDataSource` és `TenantDataEraser` szerződésekhez.
- Adatvédelmi alapok S8 QA: a munkaterület törlésekor a vevők anonimizálása csak a módosult sort számolja.
- Adatvédelmi alapok S7 (7a., D4): `Privacy\CustomerPersonalDataSource` és `CustomerPersonalDataEraser` (vevő export és anonimizálás), regisztrálva a Core címkéin.

- A vevőlista (`customers.index`) és a `CustomerDirectory` (`find`, `search`) a Core `PersonalDataAccessLog` szerződésén át `privacy.access.*` bejegyzést ír az audit naplóba (cél, rekordszám, adatkörök; érték nélkül).
- Új Customers modul (`fountaintrade/module-customers` 2.0.0, `core ^2.0`): path-csomag, `module.json`, `CustomersServiceProvider`, migráció, fordítások, teszt.
- Tenant-scoped vevőtörzs (`customers_customers`): név, típus (magánszemély, belföldi cég, EU-s cég, EU-n kívüli cég), adószám, e-mail, telefon, ország, irányítószám, város, cím, megjegyzés, aktív jelző.
- Vevőkezelés: `/app/customers` lista kereséssel, létrehozás, módosítás, törlés; JSON-válasz is. A keresőkifejezés a létrehozás, szerkesztés és törlés után is megmarad; a kifejezés hossza 100 karakterre vágva.
- Az audit `subject_type` `customers_customer`.
- Nyilvános szerződés: `Contracts\CustomerDirectory`, `CustomerData`, `CustomerType`.
- Események: `CustomerCreated`, `CustomerUpdated`, `CustomerDeleted`; a modul audit naplóba írja őket.
- Jogosultság: `customers.view` és `customers.manage` (Tulajdonos, Vezető); `docs/permissions.md` mátrix és HTTP-mátrix teszt.
- `en`/`hu` fordítások.
- Import-előfeltétel (D20): új `tax_number_key` oszlop (nullable, 32) és `(tenant_id, tax_number_key)` index, bővítő migráció; a kulcs az adószám szóköz-, kötőjel- és nbsp-mentes, nagybetűs alakja, a megjelenített adószám változatlan. `BackfillCustomerTaxNumberKey` sorfeladat és `ft:customers:backfill-tax-number-key` parancs (a telepítés `deploy.expand_commands` lépése), valamint `CustomerTaxKeyRepair` lusta, bérlőnkénti javítás a régi kiadás által kulcs nélkül írt sorokra.
- Vevő-írási felület kivonva: `Services\CustomerWriter` (létrehozás/módosítás tranzakcióban, kulcs írása, commit utáni esemény), `CustomerInputNormalizer`, `CustomerRules`; az űrlapok és a vevő-importcélpont ugyanezt használja.
- `Import\CustomerImportTarget` (`customers` célpont, `customers.manage`, `import.customers` flag): mezők, típuskövetkeztetés, kulcssorrend adószám → e-mail (+ opcionális név/cím összetett kulcs), `ambiguous_match`, `key_conflict`; csak a `CustomerWriter`-en át ír.
- `CustomerCreated` és `CustomerUpdated` opcionális záró `?int $importRunId = null` paramétert kapott; az audit kontextus csak nem null értéknél tartalmaz `import_run_id`-t.
- `en`/`hu` fordítások az importhoz (`customers::import.*`).
