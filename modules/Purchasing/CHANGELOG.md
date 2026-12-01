# Purchasing – változásnapló

## 2.0.0 (fejlesztés alatt)

- Új Purchasing modul (`fountaintrade/module-purchasing` 2.0.0): bérlői beszállítói törzs és áruátvételek.
- `purchasing_suppliers` / `purchasing_receipts` / `purchasing_receipt_lines` táblák; `SupplierDirectory`, `SupplierData`, `PurchaseReceiptDirectory`, `PurchaseReceiptData`, `PurchaseReceiptLineData` szerződések.
- Beszállító CRUD és áruátvétel (`/app/purchasing`), en/hu felület és súgó; nettó/ÁFA/bruttó a Core `VatCalculator`-ral, bérlői pénznemben.
- Az áruátvétel az Inventory `StockLedger`-en `receipt` készletmozgást ad; hiba esetén teljes visszagördülés.
- `SupplierCreated`, `SupplierUpdated`, `SupplierDeleted`, `PurchaseReceived` események és audit; `purchasing.view` / `.manage` jogosultságok.
- `PurchaseReceiptDirectory::between(from, to)` a riportokhoz (zárt időszak, `received_at` szerint).
- Beszerzési rendelés, devizás beszerzés és készletértékelés nélkül (későbbi szeletek).
