# Purchasing modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Purchasing/AGENTS.md`](../../../modules/Purchasing/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `purchasing_suppliers` / `purchasing_receipts` / `purchasing_receipt_lines` táblák; `Supplier`, `Receipt`, `ReceiptLine` a `BelongsToTenant` traittal.
- Beszállítói törzs: lista, létrehozás, módosítás, törlés; név, adószám, e-mail, telefon, ország, irányítószám, város, cím, megjegyzés, aktív jelző.
- Áruátvétel: telephely, opcionális beszállító, megjegyzés és egy vagy több katalógus-tétel (cikkszám, mennyiség, nettó egységköltség, ÁFA-kulcs). A beszállító neve pillanatképként a bizonylatra kerül.
- Az összegek a bérlő pénznemében, a Core `VatCalculator`-ral; a nettó/ÁFA/bruttó tétel- és bizonylatszinten számolódik.
- Minden áruátvételi tétel `receipt` okú készletmozgást ad az Inventory `StockLedger` szerződésén át; hiba esetén a teljes bizonylat visszagördül.
- `/app/purchasing` oldal és `/app/purchasing/help` súgó, en/hu; JSON-válasz is.
- `Purchasing\Events\SupplierCreated` / `SupplierUpdated` / `SupplierDeleted` / `PurchaseReceived` és `RecordPurchaseAudit`.
- A beszállítót az űrlap és az import is a `Services\SupplierWriter`-en át írja (`SupplierInputNormalizer`: trim, e-mail kisbetűs, országkód nagybetűs, a név ismétlődő szóközei összevonva; `SupplierRules`: a validációs szabályok, az űrlap és az import közös forrása). A `tax_number_key` (az adószám szóköz, nbsp és kötőjelek nélkül, nagybetűs alakja) minden íráskor töltődik; a megjelenített `tax_number` marad, ahogy a felhasználó megadta.
- **Import (I3):** `Import\SupplierImportTarget` (`suppliers`, modul `purchasing`, jog `purchasing.manage`, flag `import.suppliers`, a Core `ImportTarget` szerződés, `core.import.targets` tag). Kulcsok prioritási sorrendben: normalizált adószám (`tax_number_key`, egyenlőség az indexen), ennek híján a normalizált név (kis- és nagybetű, ismétlődő szóköz nem számít; ékezet-érzékeny). A név keresése az `(tenant_id, name)` indexen a `utf8mb4_unicode_ci` szerinti jelölteket hozza (az `Kovács` és `Kovacs` egyformának számít), a végső egyezést a célpont a normalizált, ékezet-érzékeny összehasonlítással dönti el; a jelölteket lapozva olvassa, csendes vágás nincs. Több találat `ambiguous_match` (a sor kimarad); kulcs nélküli sor nincs, mert a név kötelező (üres név `required_missing`). `on_existing=skip` kihagyja a meglévőt, a változatlan sor nem ír (nincs `updated_at`, esemény, audit). Az adószám-kulcsú egyezésnél a név frissülhet; a név-kulcsú egyezésnél a név nem íródik át (csak a kis-/nagybetűs eltérés miatt). Futásszintű opció nincs.
- A flag a Purchasing modulban nincs: a `purchasing.view`/`.manage` jogosultság a kapu; az import az `import.suppliers` flag (alapból ki) mögött van, és csak az Üzlet csomagtól elérhető (`Entitlements::hasModule('purchasing')`).
## Adatalanyi jogok (7a. S7)

- `Privacy\SupplierPersonalDataSource` és `Privacy\SupplierPersonalDataEraser` (`supplier` tárgy, `priority()` 100): az export a beszállító rekordját és a bevételezései megjegyzéseit adja; a törlő anonimizálja (név `[anonymized #id]`, adószám, e-mail, telefon, cím, megjegyzés ürül, inaktív; a bevételezések `note` mezője is ürül), a bevételezések (`supplier_id`, `supplier_name` pillanatkép) számviteli bizonylatként maradnak (`retained`, `accounting_records`). A felvételhez külön gomb a beszállítói oldalon még nincs; a Core `POST /app/privacy/requests` `subject_type=supplier` értékkel működik.

- `Privacy\SupplierTenantData` (S8; `TenantPersonalDataSource` és `TenantDataEraser`, `priority()` 100): a munkaterület exportja a bérlő összes beszállítóját tartalmazza; a munkaterület törlésekor minden beszállító anonimizálódik, a bevételezések maradnak (`retained`).

- `Privacy\ExpiredReceiptAnonymizer` (`ExpiredRecordAnonymizer`, szabály `purchasing.receipts`): a számviteli idő lejárta után a bevételezés beszállító-hivatkozása és neve, megjegyzése és a készítő azonosítója ürül, a sorok leírása `[anonymized]` lesz (`received_at` szerint); az összegek maradnak. Az `ft:retention:anonymize-expired` hívja.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek beszállítója és áruátvétele | A listáz | B adatai nem látszanak | Teszt |
| 2 | A felhasználója | B beszállítóját módosítja/törli | 404, B adata változatlan | Teszt |
| 3 | A felhasználója | B beszállítójával áruátvételt rögzít | 422 a `supplier_id` mezőn, nem keletkezik bizonylat | Teszt |
| 4 | A felhasználója | B telephelyére vételez | 422 a `location_id` mezőn, nem keletkezik bizonylat | Teszt |
| 5 | Vezető | érvényes beszállítót hoz létre | normalizált országkód/e-mail mentődik, audit készül | Teszt |
| 6 | Vezető | áruátvételt rögzít | a tételek mentődnek, a készlet a telephelyen nő, audit készül | Teszt |
| 7 | Vezető | többtételes, eltérő ÁFA-kulcsú áruátvételt rögzít | a nettó/ÁFA/bruttó összeg helyes, minden tétel a saját készletmozgását kapja | Teszt |
| 8 | Vezető | ismeretlen vagy inaktív cikkszámú, illetve inaktív telephelyű áruátvételt rögzít | 422, nem keletkezik bizonylat és készletmozgás | Teszt |
| 9 | Beszállító törlése egy áruátvétel után | a beszállítót törli | a bizonylat megmarad a beszállító nevének pillanatképével | Teszt |
| 10 | Pénztáros vagy Könyvelő | listázna vagy kezelne | 403 | Teszt (mátrix) |
| 11 | nincs bérlő-kontextus | a szerződést hívja | `MissingTenantContext` | Teszt |

## Import: visszavonás (I5)

- A `SupplierImportTarget::revert()` (I5): a létrehozott beszállítót a `SupplierDeletion`-nel törli (a vezérlő is ezt használja, az esemény commit után megy ki), ha nincs rá átvétel (`PurchaseReferenceGuard`); a módosítottnál a korábbi mezőket írja vissza. A `PurchaseReferenceGuard` a termékre is jelzi az átvételi sort. Részletek: Import `details.md`.

## Nyilvános szerződések

- `Contracts\SupplierDirectory`: `all(): list<SupplierData>`, `find(id): ?SupplierData`; bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\PurchaseReportSource` (2026-12-11, additív, a Reports riportjaihoz): `receiptsBetween(CarbonImmutable $from, CarbonImmutable $to): list<PurchaseReceiptSummary>` (`id`, `supplierName`, `receivedAt`, nettó/ÁFA/bruttó; `received_at` szerint rendezve, a `PurchaseReceiptDirectory::between` határaival), a tételsorok betöltése nélkül; bérlőre szűrve, kontextus nélkül `MissingTenantContext`. Teszt: `PurchaseReportSourceContractTest`.
- `Contracts\PurchaseReceiptDirectory`: `find(id): ?PurchaseReceiptData`, `recent(limit = 20): list<PurchaseReceiptData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<PurchaseReceiptData>` (zárt időszak, `received_at` szerint); bérlőre szűrve.
- `Contracts\SupplierData`, `PurchaseReceiptData`, `PurchaseReceiptLineData`.
- `Contracts\InvalidPurchase` (`reason`): `unknown_tenant`, `unknown_supplier`, `unknown_location`, `inactive_location`, `unknown_product`, `inactive_product`, `empty_lines`, `invalid_line`.

## Kiadott események

- `SupplierCreated`, `SupplierUpdated`, `SupplierDeleted` (`tenantId`, `supplierId`, név, `actorId`, `occurredAt`, `toAuditContext()`). A `SupplierCreated` és a `SupplierUpdated` opcionális záró `?int $importRunId = null` paramétert kap; az audit kontextus csak nem null értéknél viszi az `import_run_id` kulcsot.
- `PurchaseReceived` (`tenantId`, `receiptId`, `supplierId`, `locationId`, `currencyCode`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját négy eseményét a `RecordPurchaseAudit` naplózza (`purchasing.supplier.created` / `.updated` / `.deleted`, `purchasing.receipt.received`; subject `purchasing_supplier` / `purchasing_receipt`).

## Táblák

- `purchasing_suppliers` (`tenant_id`, `name`, `tax_number`, `tax_number_key` nullable string(32), `email`, `phone`, `country_code`, `postal_code`, `city`, `address_line`, `notes`, `active`, időbélyegek; index `(tenant_id, name)` és `(tenant_id, tax_number_key)`). A `tax_number_key` bővítő migrációval jött (`2026_12_06_120000`); a meglévő sorokat a `ft:purchasing:backfill-supplier-tax-number-key` (`Backfill` sorfeladat, a `deploy.expand_commands` része, a telepítés expand-lépése) tölti fel, a régi kiadás által kulcs nélkül írt sorokat a `SupplierTaxKeyRepair` az import első sora előtt bérlőnként pótolja. Az adószám csak szóközt/kötőjelet tartalmazó sora `''` kulcsot kap (a keresés ezt nem használja).
- `purchasing_receipts` (`tenant_id`, `supplier_id` nullable, `supplier_name` pillanatkép, `location_id`, `currency_code`, net/vat/gross, `note`, `actor_id`, `received_at`, időbélyegek; egyedi `(tenant_id, id)`, index `(tenant_id, received_at, id)`).
- `purchasing_receipt_lines` (`tenant_id`, `receipt_id`, `product_id`, `description`, `quantity` `decimal(12,3)`, `unit_cost_net`, `vat_rate_basis_points`, net/vat/gross; kompozit FK a bizonylatra, cascade).

## Jogosultságok

| Művelet | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| `purchasing.view` (lista, súgó) | szabad | szabad | tilos | tilos |
| `purchasing.manage` (beszállító, áruátvétel) | szabad | szabad | tilos | tilos |

A mátrix a `docs/permissions.md` `## purchasing` szakaszában; a Könyvelő olvasási joga a beszerzési riportok szeletével jön.

## Nyitott feladatok

- Beszerzési rendelés (rendelés → visszaigazolás → áruátvétel), szállítólevél-egyeztetés és részszállítás.
- Beszállítói elszámolás, tartozás és fizetési ütemezés; a Cash/Invoicing szeletekkel való összekötés.
- Devizás beszerzés és árfolyam; most a bérlő pénzneme.
- Készletértékelés (súlyozott átlag, FIFO) és annak követése az áruátvételkor; most csak mennyiség.
- Beszállító keresése/lapozása; most teljes lista. A tömeges beszállító-import (I3) kész, CSV-ből: [`import-module-design.md`](../../import-module-design.md), 6. pont. **Halasztva:** a beszerzési ár és a cikk–beszállító kapcsolat importja (nincs ilyen mező vagy modell a Purchasing/Catalog oldalon: az áruátvétel tételei készletmozgást adnak, nem törzsadatot; az I4/I6 szelet előfeltétele a Catalog árszelete); az XLSX/XLS (I2); a visszavonás (I5). A régi, kétszeres belső szóközt tartalmazó nevek (az írás előtti sorok) csak akkor egyeznek név alapján, ha a fájlbeli név ugyanígy tartalmazza a szóközt; az első mentés vagy import utáni név már összevont.
- A vevő/beszállító törzs közös címtárként való kezelése (jelenleg külön modell).
