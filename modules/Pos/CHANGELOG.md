# POS – változásnapló

## 2.0.0 (fejlesztés alatt)

- Új POS modul (`fountaintrade/module-pos` 2.0.0): online eladás telephelyen, katalógus- és kézi tételekkel.
- `pos_sales` / `pos_sale_lines` táblák, `SaleData`/`SaleLineData`/`PaymentMethod` szerződés, `SaleDirectory` olvasási felület.
- Készletkiadás a `StockLedger` szerződésen át; elégtelen készletnél az eladás nem jön létre.
- Készpénz/kártya fizetés, visszajáró; ÁFA a Core `VatCalculator`-ral, bérlői pénznemben.
- `SaleCompleted` esemény és `pos.sale.completed` audit; a Cash modul a készpénzes eladást mozgásként rögzíti.
- `/app/pos` oldal, en/hu felület és súgó; `pos.sales.view` / `pos.sales.sell` jogosultságok.
- `SaleDirectory::between(from, to)` a riportokhoz (zárt időszak, `completed_at` szerint).
- A `StoreSaleRequest` `lines.*.vat_rate_bp` mezője az engedélyezett magyar ÁFA-kulcsokra (`0`, `500`, `1800`, `2700`) korlátozva.
