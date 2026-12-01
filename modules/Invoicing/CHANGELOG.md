# Invoicing – változásnapló

## 2.0.0 (fejlesztés alatt)

- Új Invoicing modul (`fountaintrade/module-invoicing` 2.0.0): bérlői piszkozat-számlák rögzített vevő-pillanatképpel és tételekkel.
- `invoicing_invoices` / `invoicing_invoice_lines` táblák; `InvoiceDirectory`, `InvoiceData`, `InvoiceLineData`, `InvoiceStatus` szerződés.
- Piszkozat CRUD (`/app/invoicing`), en/hu felület és súgó; nettó/ÁFA/bruttó a Core `VatCalculator`-ral, bérlői pénznemben.
- `InvoiceDrafted`, `InvoiceUpdated`, `InvoiceDeleted` események és audit; `invoicing.invoices.view` / `.manage` jogosultságok.
- `InvoiceDirectory::between(from, to)` a riportokhoz (zárt időszak, `created_at` szerint).
- Kiállítás, számozás, szolgáltató és PDF nélkül (későbbi szeletek).
