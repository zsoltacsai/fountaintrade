### 2026-12-09, Claude, Adatvédelmi alapok S7: beszállító export és anonimizálás (`feat/data-protection-data-subject-rights`)
- Készült: `Privacy\SupplierPersonalDataSource` és `SupplierPersonalDataEraser` (anonimizálás; a bevételezések számviteli bizonylatként maradnak, `retained`). A felvételhez külön gomb a beszállítói oldalon még nincs.
- Szerződésváltozás: a Core szerződéseit használja (`PersonalDataSource`, `PersonalDataEraser`, címkével); a modul saját szerződése nem változott.
- Részletek: [`details.md`](../details.md), a szelet leírása: [`docs/data-protection.md`](../../../data-protection.md) 7. szakasz.
