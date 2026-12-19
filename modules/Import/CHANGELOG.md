# Import – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Import/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Import`.

## 2.3.0

- Új `import.stock-thresholds` feature flag az Inventory `stock_thresholds` (minimum készlet) célpontjához; a motor a célpont nevét `<modul>::import.targets.<kulcs>` alatt is keresi (`Support\TargetLabel`), így egy modul több célpontot adhat.
- Tesztek: a visszavonás oldal-útvonala (`ImportRevertBrowserFlowTest`), 10 500 soros futás időmérése és memóriakorlátja a CI-ban (`ImportLargeRunTest`), a Windows-1250 / ISO-8859-2 megkülönböztetés generált magyar mintával (`EncodingDistinctionTest`, `ImportEncodingFlowTest`).

## 2.2.0

- A hibák és figyelmeztetések soronként, mezőnévvel mondatban jelennek meg („A(z) 5. sorban hiányzik a(z) Cikkszám.”); a hibajelentés CSV mezőcímkét és mondatot ad, és megismétli az eredeti fájl fejlécét, így a javított sorok újra feltölthetők.
- Az import felülete lépésenkénti varázsló: lépésjelző, mintafájl és mezőlista a feltöltésnél, automatikusan felismert oszlopok mintaértékekkel, haladó beállítások összecsukva, ellenőrzés, indítás előtti áttekintés (a böngésző-megerősítő ablak helyett), eredmény; a hibák soronként, mezőnévvel, mondatban jelennek meg.

## 2.1.0

- Javítás (Fable-átvizsgálás M1): a `ProcessImportRun` `WithoutOverlapping` zárat kap (`import-run:<id>`, lejárat = az időkorlát), így a sor újrakiadása nem futtathatja párhuzamosan ugyanazt az importot.
- A hibás reguláris kifejezést tartalmazó importprofil elutasítása nem ad külön PHP-figyelmeztetést.

## 2.0.0

- Pilot-migráció: átállási áttekintő (`/app/import/migration`) a javasolt lépéssorrenddel, a lépések állapotával és a következő lépéssel, valamint letölthető átállási jelentés (CSV, fájlnév és cellaérték nélkül); az `import/Index` a `?target=` lekérdezéssel előválasztja a célpontot.
- Új `import.boms` feature flag a Manufacturing `boms` import-célpontjához (a célpont a Manufacturing modulban él).
- A forrásfájlok lemeze az `APP_FILES_DISK` környezeti változóból jön (`import.disk`, alapérték a `FILESYSTEM_DISK` értéke (éles telepítésben a compose `s3`-ra állítja)); a lemez átbillentése env-csere, a tárolt útvonalak változatlanok.

- I5: futás visszavonása (`import.undo` flag és jogosultság, alapból ki): a befejezett futás létrehozott és módosított rekordjait a célpont `revert()`-je állítja vissza (törlés hivatkozás nélkül, a módosult mezők visszaírása, készletnél ellenmozgás), csak ha a rekord azóta nem változott (HMAC-ujjlenyomat) és nincs rá hivatkozás. Új `import_run_changes` tábla (a korábbi állapot titkosítva), új `import_runs` oszlopok és állapotok (`reverting`, `reverted`, `partially_reverted`), `POST runs/{run}/revert`, `GET runs/{run}/revert-report.csv`, értesítés és audit, `ft:import:prune` a lejárt változásokra, `import.undo_window_days` (14).
- I6: mentett hozzárendelés-sablonok (`import_templates`, `GET/POST templates`, `DELETE templates/{id}`; fejléc-alapú feloldás, `import.max_templates` 50) és sablon-választás a futás oldalán.
- I4: profil-motor (`modules/Import/profiles/*.json`, szigorú betöltő, ujjlenyomat-alapú felismerés, sor- és rekordszabályok) és két profil: JutaSoft „Raktárkészlet lista” (XLSX) és Axel Pro termék export (XLS/XLSX), a termék- és az induló készlet-célpontra. A felhasználó feltöltéskor profilt választ, vagy a fejlécből felismert profilt megerősíti; a hozzárendelés utána is szerkeszthető. Új `import_runs.profile` és `profile_version` oszlop (bővítő migráció), új hibakódok (`profile_*`, `vat_ratio_mismatch`, `vat_rate_ambiguous`, `vat_rate_underivable`, `unsupported_currency`), a `import.run.started` audit a profilkulcsot és -verziót viszi. A profil által kihagyott sorok külön számlálót kapnak (`import_runs.rows_profile_skipped`), a profilhibák a `profile` mező alatt jelennek meg, a hibás profilfájl naplózva kimarad (nem 500-as hiba), a feltöltő a fájl formátumához illő profilokat kínálja.
- I2: XLSX és XLS olvasó (`phpoffice/phpspreadsheet` 5.12.0): lap kiválasztása (rejtett lap nem), ablakos olvasás, a szám cellák egész/szöveg alakra normalizálása (`5997412751154.0` → `5997412751154`), a 11–14 jegyű szám cella `possible_lost_leading_zeros` és a képlet cella `formula_cell` figyelmeztetése, 1900/1904 dátumrendszer, képlet nem értékelődik ki. Biztonság: zip-bomba (méret, arány, bejegyzésszám, útvonal), OLE2 szerkezet-ellenőrzés, XXE/entitás elutasítás, makrós/jelszavas/hibás fájl elutasítása, idő- és memóriaplafon, `max_cells`. Új `import_runs.sheet` és `import_runs.sheets` oszlop (bővítő migráció).
- I2 biztonsági QA-javítások: a guard-ítélet gyorsítótára (az előnézet nem futtatja újra az archívum-ellenőrzést), a vezető nulla figyelmeztetés 11–14 jegyre bővítve, az `OleGuard` célzott tesztjei, a globális naptár-állapot korlátként dokumentálva.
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
