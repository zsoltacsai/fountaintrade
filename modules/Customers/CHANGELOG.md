# Customers – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Customers/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Customers`.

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
