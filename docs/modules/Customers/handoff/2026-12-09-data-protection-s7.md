### 2026-12-09, Claude, Adatvédelmi alapok S7: vevő export és anonimizálás (`feat/data-protection-data-subject-rights`)
- Készült: `Privacy\CustomerPersonalDataSource` és `CustomerPersonalDataEraser` (anonimizálás: név `[anonymized #id]`, e-mail, telefon, adószám, cím, megjegyzés ürül, inaktív; az azonosító marad), regisztráció a Core címkéin; a kérelmet a Vevők oldal sorában lehet felvenni.
- Szerződésváltozás: a Core szerződéseit használja (`PersonalDataSource`, `PersonalDataEraser`, címkével); a modul saját szerződése nem változott.
- Részletek: [`details.md`](../details.md), a szelet leírása: [`docs/data-protection.md`](../../../data-protection.md) 7. szakasz.
