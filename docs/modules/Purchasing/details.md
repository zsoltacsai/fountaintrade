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
- Nincs feature flag: a Tulajdonos/Vezető számára teljes szelet.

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

## Nyilvános szerződések

- `Contracts\SupplierDirectory`: `all(): list<SupplierData>`, `find(id): ?SupplierData`; bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\PurchaseReceiptDirectory`: `find(id): ?PurchaseReceiptData`, `recent(limit = 20): list<PurchaseReceiptData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<PurchaseReceiptData>` (zárt időszak, `received_at` szerint); bérlőre szűrve.
- `Contracts\SupplierData`, `PurchaseReceiptData`, `PurchaseReceiptLineData`.
- `Contracts\InvalidPurchase` (`reason`): `unknown_tenant`, `unknown_supplier`, `unknown_location`, `inactive_location`, `unknown_product`, `inactive_product`, `empty_lines`, `invalid_line`.

## Kiadott események

- `SupplierCreated`, `SupplierUpdated`, `SupplierDeleted` (`tenantId`, `supplierId`, név, `actorId`, `occurredAt`, `toAuditContext()`).
- `PurchaseReceived` (`tenantId`, `receiptId`, `supplierId`, `locationId`, `currencyCode`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját négy eseményét a `RecordPurchaseAudit` naplózza (`purchasing.supplier.created` / `.updated` / `.deleted`, `purchasing.receipt.received`; subject `purchasing_supplier` / `purchasing_receipt`).

## Táblák

- `purchasing_suppliers` (`tenant_id`, `name`, `tax_number`, `email`, `phone`, `country_code`, `postal_code`, `city`, `address_line`, `notes`, `active`, időbélyegek; index `(tenant_id, name)`).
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
- Beszállító keresése/lapozása, tömeges import; most teljes lista. A tömeges import terve: [`import-module-design.md`](../../import-module-design.md), 6. pont (`SupplierWriter` kivonása, `SupplierImportTarget`, `(tenant_id, tax_number)` index; az I3 szelet, csak az Üzlet csomagtól).
- A vevő/beszállító törzs közös címtárként való kezelése (jelenleg külön modell).
