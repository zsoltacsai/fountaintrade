### 2026-12-09, Claude, Adatvédelmi alapok S7: számla vevő-pillanatkép export, a számla érintetlen (`feat/data-protection-data-subject-rights`)
- Készült: `Privacy\InvoiceBuyerPersonalDataSource` és `InvoiceBuyerPersonalDataEraser` (egyezés a vevő adószámán a `CustomerDirectory` szerződésen át; a számla a törvényi megőrzési ideig módosítatlan, csak `retained` darabszám).
- Szerződésváltozás: a Core szerződéseit használja (`PersonalDataSource`, `PersonalDataEraser`, címkével); a modul saját szerződése nem változott. A `module.json` `requires` listája bővül a `customers` modullal (csak a `Contracts` használata).
- Részletek: [`details.md`](../details.md), a szelet leírása: [`docs/data-protection.md`](../../../data-protection.md) 7. szakasz.
