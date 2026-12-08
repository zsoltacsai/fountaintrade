### 2026-12-09, Claude, Adatvédelmi alapok S7: eladások exportja és a megjegyzés ürítése (`feat/data-protection-data-subject-rights`)
- Készült: `Privacy\SalePersonalDataSource` és `SalePersonalDataEraser` (a vevőhöz kötött eladások exportja; törléskor az eladás és a `customer_id` marad, a `note` ürül; `retained`, jogalap `accounting_records`).
- Szerződésváltozás: a Core szerződéseit használja (`PersonalDataSource`, `PersonalDataEraser`, címkével); a modul saját szerződése nem változott.
- Részletek: [`details.md`](../details.md), a szelet leírása: [`docs/data-protection.md`](../../../data-protection.md) 7. szakasz.
