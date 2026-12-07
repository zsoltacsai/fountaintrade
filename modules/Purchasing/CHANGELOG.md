# Purchasing – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Purchasing/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Purchasing`.

## 2.0.0 (fejlesztés alatt)

- Import (I3): `SupplierImportTarget` (`suppliers` célpont, kulcsok: adószám, majd név), a beszállítót az űrlap és az import is a `Services\SupplierWriter`-en át írja (`SupplierInputNormalizer`, `SupplierRules`); új, bővítő migráció: `purchasing_suppliers.tax_number_key` (nullable) és `(tenant_id, tax_number_key)` index, `ft:purchasing:backfill-supplier-tax-number-key` (a telepítés expand-lépése), lusta bérlőnkénti javítás. `SupplierCreated` / `SupplierUpdated` új, opcionális záró `importRunId` paramétert kap. A beszállító neve az írásnál összevonja az ismétlődő szóközöket.

- Új Purchasing modul (`fountaintrade/module-purchasing` 2.0.0): bérlői beszállítói törzs és áruátvételek.
- `purchasing_suppliers` / `purchasing_receipts` / `purchasing_receipt_lines` táblák; `SupplierDirectory`, `SupplierData`, `PurchaseReceiptDirectory`, `PurchaseReceiptData`, `PurchaseReceiptLineData` szerződések.
- Beszállító CRUD és áruátvétel (`/app/purchasing`), en/hu felület és súgó; nettó/ÁFA/bruttó a Core `VatCalculator`-ral, bérlői pénznemben.
- Az áruátvétel az Inventory `StockLedger`-en `receipt` készletmozgást ad; hiba esetén teljes visszagördülés.
- `SupplierCreated`, `SupplierUpdated`, `SupplierDeleted`, `PurchaseReceived` események és audit; `purchasing.view` / `.manage` jogosultságok.
- `PurchaseReceiptDirectory::between(from, to)` a riportokhoz (zárt időszak, `received_at` szerint).
- Beszerzési rendelés, devizás beszerzés és készletértékelés nélkül (későbbi szeletek).
