# Import – változásnapló

## 2.0.0 (fejlesztés alatt)

- Termék-célpont (Catalog, `import.products` flag): a célpontok flagjei függetlenek, az Import oldalai addig érhetők el, amíg legalább egy célpont flagje be van kapcsolva (`import.available` útvonal-middleware); a menüpont is bármelyik flaghez igazodik.
- Új Import modul (`fountaintrade/module-import` 2.0.0, `core ^2.0`): általános import-motor és az I1 szelet, a vevő-CSV import.
- Feltöltés-biztonság: 20 MB, 100 000 sor, 200 oszlop, 32 767 karakteres cella; kiterjesztés és tartalom egyeztetése (XLSX/XLS álcázott CSV elutasítva); a forrásfájl a `tenants/{bérlő}/imports/{futás}/source.csv` kulcson, 24 óra (nem indított) vagy 7 nap (befejezett) megőrzéssel.
- Kódolás- és elválasztó-felismerés (BOM, UTF-8, UTF-16, Windows-1250, ISO-8859-2; `;`, `,`, tabulátor), felülbírálható felületről; fejlécsor kiválasztható.
- Oszlop-hozzárendelés javaslattal, előnézet (20 sor), beállítások (`on_existing`, `empty_value`, `error_policy` és a célpont saját opciói).
- Ellenőrzés, próbafuttatás (visszagörgetett tranzakció, esemény és audit nélkül) és indítás; szakaszos (200 soros) feldolgozás, megszakítás szakaszhatáron, folytatás újraindítás után, soronkénti főkönyv (`import_run_rows`).
- Idempotencia: változatlan sor nem ír, nem küld eseményt és nem auditál; a fájlon belüli duplikáció (`duplicate_key_in_file`) és a többértelmű egyezés (`ambiguous_match`) hiba.
- Hibajelentés: `;` elválasztós, UTF-8 BOM-os CSV, minden cella képletsemlegesítve.
- Jogosultság: `import.view`, `import.run` (Tulajdonos, Vezető) és a célpont saját jogosultsága; `import.customers` feature flag (alapból ki).
- Audit: `import.run.created|started|completed|cancelled|failed`, `import.file.deleted`.
- `ft:import:prune` (naponta): lejárt forrásfájlok és 90 napnál régebbi főkönyvsorok törlése.
- `en`/`hu` fordítások, `/app/import` felület.
- I3: beszállító-CSV célpont (`suppliers`, a Purchasing modul valósítja meg); `import.suppliers` feature flag (alapból ki); az útvonalakat és a menüt a célpont-flagek közül bármelyik aktiválja.
- `error_policy=require_clean`: a `require_clean_blocking_warnings` konfiguráció kódjait hordozó figyelmeztetések is tiltják az indítást (`blocking_warnings_present`).
- I6: `import.stock` feature flag (induló készlet célpont, Inventory); a menüpont `feature` listája bővült (az útvonalakat az `import.available` kapuzza).
