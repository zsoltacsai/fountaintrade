# Invoicing – változásnapló

## 2.0.0 (fejlesztés alatt)

- InvoiceProvider szerződés issue, módosítás, sztornó, idempotenciakulcs, kapcsolatpróba és PDF-lekérés műveletekkel.
- Atomos, bérlőnkénti és évenkénti számlaszám-sorozat `lockForUpdate()` zárolással; kiállítási státusz, számlaszám és audit-esemény.
- Piszkozat módosító és negatív összegű sztornó bizonylat az eredeti számlához kapcsolva; kiállított számla nem szerkeszthető és nem törölhető.
- A Könyvelő csak olvashatja a számlákat; kezelési és kiállítási jogosultságot nem kap.
- PDF-renderer és objektumtárba mentés még nincs.
- Új Invoicing modul (`fountaintrade/module-invoicing` 2.0.0): bérlői piszkozat-számlák rögzített vevő-pillanatképpel és tételekkel.
- `invoicing_invoices` / `invoicing_invoice_lines` táblák; `InvoiceDirectory`, `InvoiceData`, `InvoiceLineData`, `InvoiceStatus` szerződés.
- Piszkozat CRUD (`/app/invoicing`), en/hu felület és súgó; nettó/ÁFA/bruttó a Core `VatCalculator`-ral, bérlői pénznemben.
- `InvoiceDrafted`, `InvoiceUpdated`, `InvoiceDeleted` események és audit; `invoicing.invoices.view` / `.manage` jogosultságok.
- `InvoiceDirectory::between(from, to)` a riportokhoz (zárt időszak, `created_at` szerint).
- PDF-renderer és objektumtárba mentés, aktív provider-feloldás, külső szolgáltatói modulok, NAV-adatszolgáltatás és országonkénti jogi validáció külön szelet.
