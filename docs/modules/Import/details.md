# Import modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok. A rövid, kötelező rész: [`modules/Import/AGENTS.md`](../../../modules/Import/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md). A teljes terv: [`import-module-design.md`](../../import-module-design.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- **Szelet:** I1 (ügyfél-CSV), I3 (beszállító-CSV), az I4 termék-célpontja a Catalog mai mezőire és az I6 induló készlet. A motor általános (nem ismer entitást); a célpontok: `customers` (`Customers\Import\CustomerImportTarget`), `products` (`Catalog\Import\ProductImportTarget`, részletek és döntések: Catalog `details.md`), `suppliers` (`Purchasing\Import\SupplierImportTarget`, jog `purchasing.manage`, flag `import.suppliers`, az Üzlet csomagtól) és `stock` (`Inventory\Import\StockImportTarget`; részletek: Inventory `details.md` „Import: induló készlet”). A célpontok flagjei függetlenek (`import.customers`, `import.products`, `import.suppliers`, `import.stock`); az Import útvonalai az `import.available` middleware-rel addig elérhetők, amíg legalább egy célpont flagje be van kapcsolva, a célpont-specifikus hívások a saját flagjét és jogosultságát kérik; a célpont-választó csak a látható célpontokat adja (flag, csomag és jogosultság szerint).
- **Folyamat:** feltöltés (`uploaded`) → hozzárendelés mentése (`mapped`) → ellenőrzés (`validating` → `validated` / `validation_failed`) → opcionális próbafuttatás (`dry_running` → `dry_run_done`) → indítás (`queued` → `running` → `completed` / `completed_with_errors` / `failed` / `cancelled`); a nem indított futás 24 óra után, a befejezett fájl 7 nap után `expired`. Az indítás csak akkor megy, ha a hozzárendelés és a beállítások hash-e egyezik az utoljára ellenőrzöttel (`revalidate_required` különben).
- **Fájlkezelés:** `s3` lemez (`import.disk`), kulcs `tenants/{bérlő}/imports/{futás}/source.csv`; méret, üres fájl, kiterjesztés és tartalom (ZIP/OLE jel = XLSX/XLS álcázva) ellenőrzése, oszlop- és sorkorlát, cellahossz-korlát; a fájl beolvasáskor `php://temp`-be másolódik.
- **Kódolás:** BOM → UTF-8 érvényesség → Windows-1250 (alapértelmezett az érvénytelen UTF-8-ra) / ISO-8859-2 heurisztika; UTF-16 BOM-mal. A felületről felülbírálható (kódolás, elválasztó, fejlécsor).
- **Feldolgozás:** `ProcessImportRun` (`ShouldQueue`, `TenantAware`, 3 próba, 3600 s), 200 soros szakaszok; szakaszhatáron megszakítás és szívverés; 20 egymás utáni belső hiba után a futás `internal` kóddal leáll. Újraindításnál a már lefutott sorokat a főkönyv (`import_run_rows`, egyedi `(run_id, phase, row_number)`) miatt kihagyja.
- **Próbafuttatás:** a célpont `apply()` hívása tranzakcióban, visszagörgetve; a commit utáni események és az audit így nem keletkeznek.
- **Hibajelentés:** `errors.csv`, `;` elválasztó, UTF-8 BOM, az eredeti sor celláival, minden cella képletsemlegesítve (`'` előtag `= + - @ TAB CR` esetén).
- **Párhuzamosság:** célpontonként egyszerre egy aktív futás bérlőnként (cache-zár és állapotvizsgálat); különben `run_in_progress`.
- **Felület:** `/app/import` (lista és feltöltés), `/app/import/runs/{id}` (hozzárendelés, előnézet, beállítások, összegzés, hibatábla szűrővel és lapozással, folyamatjelző `aria-live`-val, 2 mp-es lekérdezés aktív futásnál). A menüpont bármelyik célpont-flaghez és az `import.view` jogosultsághoz kötött. A beszállító-célpont flagje az `import.suppliers`.
- **Purchasing-oldal (I3):** `tax_number_key` oszlop, `SupplierWriter`, `SupplierInputNormalizer`, `SupplierRules`, `SupplierTaxKeyRepair`, `ft:purchasing:backfill-supplier-tax-number-key` (lásd a Purchasing `details.md`).
- **Customers-oldal:** `tax_number_key` oszlop (lásd a Customers `details.md`), `CustomerWriter`, `CustomerInputNormalizer`, `CustomerRules`, `CustomerTaxKeyRepair`, `ft:customers:backfill-tax-number-key` (a telepítés expand-lépése).

## Döntések (a terv 13. pontja)

| # | Döntés |
|---|---|
| D1 | Az első szelet az ügyfél-CSV. |
| D2, D3 | Közös `ImportTarget` a Core `Contracts\Import` alatt (`ImportField`, `ImportOption`, `ImportRecord`, `ImportContext`, `ImportPlan`, `ImportResult`, `ImportIssue` és enumok); a célmodul `core.import.targets` taggel regisztrál. |
| D4 | Soronkénti audit a célmodul meglévő auditjával (`import_run_id` a kontextusban) és futásszintű `import.run.*`. Mérés (R3) nem történt. |
| D5 | `CustomerCreated` és `CustomerUpdated` opcionális záró `?int $importRunId = null` paramétert kap; az audit kontextus csak nem null értéknél viszi. |
| D6 | `default` sor, szakaszos feldolgozás; külön sor/worker nincs. |
| D7 | Csak CSV, saját olvasóval; az XLSX/XLS az I2-ben. |
| D8 | 20 MB, 100 000 sor, 200 oszlop (`config/import.php`). |
| D9 | Nem indított feltöltés 24 óra, forrásfájl 7 nap, főkönyv 90 nap; a visszavonási ablak az I5-ben. |
| D10 | Kulcs nélküli sor: `missing_key` hiba; az `fallback_key=on` opcióval név + irányítószám + város + cím összetett kulcs, `fallback_key_used` figyelmeztetéssel. |
| D11 | Fájlon belüli duplikáció: az első sor érvényes, a többi `duplicate_key_in_file`. |
| D14 | Az `import` modul a Start és minden magasabb csomag modullistájában benne van (a `PlanSeeder`-ben már megvolt); a célpont a saját modulját is kéri. |
| D15 | Flag: `import.customers`, alapból ki. |
| D16 | Elhalasztva: a `CsvCell` az Import modulban él; a Core-ba költöztetés és a Reports használata Architekt-feladat. |
| D17 | Alkalmazásszintű titkosítás nincs; a szolgáltatói titkosítás a szolgáltató kiválasztásakor igazolandó. |
| D18, D19 | Profil és sablon nincs (I3); pont és összes költés oszlop nincs a vevő célpontban. |
| D20 | `customers_customers.tax_number_key` (nullable, 32), index `(tenant_id, tax_number_key)`; bővítő migráció, `Backfill` sorfeladat és lusta, bérlőnkénti javítás (`CustomerTaxKeyRepair`) az átmeneti időszak régi kiadás által írt sorai miatt. |
| D21 | Ügyfélkulcs: adószám, majd e-mail; az e-mail-egyezés kisbetűs, a többértelmű találat `ambiguous_match`, a két kulcs eltérő rekordra mutatása `key_conflict`. |
| új | `import-process` limiter (60/óra/felhasználó) az ellenőrzés, próbafuttatás és folytatás hívásaira; a feltöltés, indítás és letöltés limiterei a tervben szereplő értékek (10/óra/felhasználó és 30/óra/bérlő, 10/óra, 30/óra). |
| P | Termék-célpont (I4; a Catalog kereskedelmi szelete után vonalkód-, ár-, ÁFA- és mértékegység-mezőkkel, ld. Catalog `details.md` K1–K8): flag `import.products`; jogosultság `catalog.products.manage` + `import.run`; kulcs a cikkszám (nincs normalizált kulcs-oszlop, indoklás a Catalog `details.md`-ben); csak CSV. Az útvonalak `feature:import.customers` kapuja `import.available`-re cserélve, hogy egy célpont flagje ne függjön a másiktól. |
| D22 (I3) | Beszállítókulcs: normalizált adószám, majd normalizált név (kis-/nagybetű és ismétlődő szóköz nem számít, ékezet-érzékeny); a névnél az index jelölteket ad (lapozva), a célpont dönt. Név-kulcsú egyezésnél a név nem íródik át, adószám-kulcsúnál igen. `key_conflict` nincs (a beszállítók neve legitim módon ismétlődhet), és nincs tartalék kulcs / `missing_key`, mert a név kötelező. Beszerzési ár és cikk–beszállító kapcsolat: halasztva (nincs egyértelmű modell). |
| D23 (I3) | A flagek célpontonként kapcsolnak (`import.customers`, `import.suppliers`); az Import útvonalai és a menü akkor érhetők el, ha legalább egy célpont flagje aktív; a konkrét célpont a saját flagjével 404-et ad. |
| új | A `TargetAccess` szigorú: a modul és a célmodul `Entitlements::hasModule` értéke is igaz kell legyen, csomag nélküli bérlő 403-at kap. |

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | Vezető, érvényes CSV | feltölt | futás `uploaded`, a fájl a bérlő kulcsa alatt, `import.run.created` audit | Teszt (`ImportCustomersFlowTest`) |
| 2 | kikapcsolt `import.customers` | bármely Import útvonal | 404 | Teszt (`PermissionMatrixTest`) |
| 3 | Pénztáros vagy Könyvelő | listáz vagy feltölt | 403 | Teszt (`PermissionMatrixTest`) |
| 4 | egyéni szerep `import.run`-nal, `customers.manage` nélkül | feltölt vagy mintát tölt le | 403, a célpont nem látszik a listán | Teszt (`PermissionMatrixTest`) |
| 5 | Windows-1250, `;` elválasztós fájl | feltölt | az ékezetek helyesek, a hozzárendelés javasolt | Teszt (`ImportCustomersFlowTest`, `CsvReadingTest`) |
| 6 | érvényes hozzárendelés | ellenőrzés, majd próbafuttatás | számlálók, de nincs vevő, esemény és vevő-audit | Teszt (`ImportCustomersFlowTest`) |
| 7 | ellenőrzött futás | indítás | a vevők létrejönnek a Customers modulon át, `importRunId` az eseményen és az auditon, `import.run.started/completed`, értesítés | Teszt (`ImportCustomersFlowTest`) |
| 8 | ugyanaz a fájl újra | ellenőrzés és indítás | minden sor változatlan, nincs új vevő, esemény vagy audit; az előző futás jelzett | Teszt (`ImportCustomersFlowTest`) |
| 9 | meglévő vevő `12345678-1-23` adószámmal | sor `12345678123` | ugyanaz a vevő frissül | Teszt (`ImportCustomersFlowTest`, Customers tesztek) |
| 10 | hibás, duplikált, kulcs nélküli sorok | ellenőrzés | `required_missing`, `invalid_value`, `duplicate_key_in_file`, `missing_key`; a sorok nem íródnak | Teszt (`ImportCustomersFlowTest`) |
| 11 | `error_policy=require_clean` és hibás sor | indítás | 422, nincs írás | Teszt (`ImportCustomersFlowTest`) |
| 12 | ellenőrzés után módosított hozzárendelés | indítás | 422 (`revalidate_required`) | Teszt (`ImportCustomersFlowTest`) |
| 13 | képlet-kezdő érték a fájlban | ellenőrzés, hibajelentés | figyelmeztetés; a jelentésben `'` előtaggal | Teszt (`ImportCustomersFlowTest`, `CsvReadingTest`) |
| 14 | futás közbeni megszakítás | a következő szakaszhatár | `cancelled`, a már írt sorok megmaradnak | Teszt (`ImportCustomersFlowTest`) |
| 15 | újraindított feladat | ugyanaz a futás újra | a kész sorok kimaradnak, nincs duplikátum | Teszt (`ImportCustomersFlowTest`) |
| 16 | futás cellaértékekkel | főkönyv és `import.*` audit | nincs benne cellaérték | Teszt (`ImportCustomersFlowTest`) |
| 17 | A és B bérlő | B az A futásán bármely útvonalat hívja | 404 | Teszt (`ImportTenantIsolationTest`) |
| 18 | túl nagy, üres, álcázott XLSX, ismeretlen kiterjesztés, sok oszlop, sok sor | feltöltés / ellenőrzés | elutasítás, nem keletkezik futás; a sorkorlát `too_many_rows` | Teszt (`ImportUploadLimitsTest`) |
| 19 | hibás hozzárendelés | mentés | 422 | Teszt (`ImportUploadLimitsTest`) |
| 20 | 11. feltöltés egy órán belül | feltöltés | 429 | Teszt (`ImportUploadLimitsTest`) |
| 21 | lejárt fájl és 90 napnál régebbi főkönyv | `ft:import:prune` | törlés, `import.file.deleted` (`expired`) audit | Teszt (`ImportCustomersFlowTest`) |
| 22 | kézi fájltörlés | törlés kérése | a fájl törlődik, `import.file.deleted` (`manual`) audit | Teszt (`ImportCustomersFlowTest`) |
| 23 | magyar és angol felület | az oldalak megnyílnak | minden szöveg a saját nyelvén | CI (`ft:i18n:check`) |
| 24 | Üzlet csomag, Vezető | beszállító-CSV: ellenőrzés, próbafuttatás, indítás | próbafuttatás nem ír; az indítás a Purchasing modulon át ír, `import_run_id` az eseményen és a `purchasing.supplier.*` auditon | Teszt (`ImportSuppliersFlowTest`) |
| 25 | meglévő beszállító `12345678-1-23` adószámmal / csak névvel (más kis-/nagybetű, szóköz) | sor `12345678123` / eltérő írású név | ugyanaz a beszállító frissül; a névnél az 50-nél több jelölt között is megtalálja | Teszt (`ImportSuppliersFlowTest`) |
| 26 | két beszállító ugyanazzal az adószámmal vagy névvel | sor ugyanazzal a kulccsal | `ambiguous_match`, a sor kimarad | Teszt (`ImportSuppliersFlowTest`) |
| 27 | Start csomag, vagy `purchasing.manage` nélküli szerep, vagy kikapcsolt `import.suppliers` | beszállító-célpont listázása/feltöltése | nem látszik / 403 / 404; csak az egyik flag kikapcsolva: az oldalak maradnak | Teszt (`PermissionMatrixTest`) |
| 28 | induló készlet fájl, `import.stock` flag, Vezető | feltölt, ellenőriz, próbafuttat, indít | a nem létező sorok a készletszintet `Adjustment` mozgással kapják, `import_run_id` az `inventory.stock.changed` auditon; a próbafuttatás nem könyvel | Teszt (`ImportStockFlowTest`, `StockImportTargetTest`) |
| 29 | ugyanaz a fájl újra | ellenőrzés és indítás | minden sor `Unchanged`, nincs új mozgás | Teszt (`ImportStockFlowTest`) |
| 30 | induló import után mozgott készlet, a régi fájl újra | ellenőrzés és indítás | a sorok `Skipped` + `stock_already_present`, a készlet változatlan; `existing_stock=reconcile` a különbözetet könyveli | Teszt (`ImportStockFlowTest`, `StockImportTargetTest`) |
| 31 | ismeretlen cikkszám/telephely, negatív, 3-nál több tizedes, túl nagy vagy kétszeri pár | ellenőrzés | soronkénti hiba, nincs írás, a jó sorok könyvelődnek | Teszt (`ImportStockFlowTest`, `StockImportTargetTest`, `QuantityParserTest`) |
| 32 | egyéni szerep `import.run`-nal, `inventory.stock.manage` nélkül; Pénztáros | feltölt | 403, a célpont nem látszik; kikapcsolt `import.stock` 404 | Teszt (`ImportStockFlowTest`) |

## Nyilvános szerződések

- A modul nem ad ki saját szerződést. A célpont-szerződés a Core-ban él: `FountainTrade\Core\Contracts\Import\ImportTarget` (`TAG = 'core.import.targets'`; `key()`, `module()`, `requiredPermission()`, `featureFlag()`, `fields()`, `options()`, `naturalKeys()`, `plan(ImportRecord, ImportContext): ImportPlan`, `apply(ImportRecord, ImportContext): ImportResult`).
- A célmodul fordítási kötelezettsége: `<modul>::import.target` (a célpont neve), a mezők és opciók `labelKey`-ei, és a saját `<modul>::import.issues.<kód>` üzenetei; az általános kódok az `import::issues.*` alatt vannak.

## Kiadott események

- Nincs. A célmodul eseményei viszik az `importRunId` mezőt (Customers: `CustomerCreated`, `CustomerUpdated`).

## Figyelt események

- Nincs.

## Beállításkulcsok

- `config/import.php`: `disk` (`s3`), `max_file_bytes`, `max_rows`, `max_columns`, `max_cell_length`, `chunk_size`, `preview_rows`, `upload_retention_hours`, `file_retention_days`, `ledger_retention_days`, `stalled_after_minutes`, `problems_per_page`, `require_clean_blocking_warnings` (figyelmeztetés-kódok, amelyeket az `error_policy=require_clean` hibaként kezel és az indítást `blocking_warnings_present` (422) hibával tiltja; ma: `quantity_separator_ambiguous`).
- Feature flagek: `import.customers`, `import.products`, `import.stock` (alapból ki).

## Táblák

- Előtag: `import_`.
- `import_runs`: futás (célpont, állapot, fázis, létrehozó, nyelv, fájlmetaadat, `source_sha256`, hozzárendelés és opciók json, `mapping_hash`, `validated_hash`, számlálók, `cancel_requested_at`, `heartbeat_at`, időbélyegek, `file_expires_at`); egyedi `(tenant_id, id)`.
- `import_run_rows`: főkönyv (`run_id`, `phase`, `row_number`, `outcome`, `entity_id`, `key_hmac`, `has_warning`, `issues` json); egyedi `(run_id, phase, row_number)`, összetett idegen kulcs az `import_runs`-ra. Az `issues` csak kódot, mezőnevet és súlyt tartalmaz; a `key_hmac` az `app.key`-ből származtatott HMAC, nem visszafejthető kulcs.

## Jogosultsági mátrix

| Művelet | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| futások listázása és megnyitása (`import.view`) | szabad | szabad | tilos | tilos |
| feltöltés, hozzárendelés, ellenőrzés, próbafuttatás, indítás, megszakítás, jelentés, fájltörlés (`import.run`) | szabad | szabad | tilos | tilos |

Az `import.run` mellé a célpont jogosultsága is kell (vevőnél `customers.manage`).

## Nyitott feladatok

- I2: XLSX/XLS olvasó; I3: sablonok és profilok; I4 bővítése (profilok, további termékmezők a Catalog szeleteivel); I5: visszavonás (`revert()`), beszállító-célpont; további célpontok flagjei.
- D16: a `CsvCell` közös Core segédbe költöztetése és a Reports CSV-exportjának átállítása (Architekt, külön PR).
- A soronkénti audit mennyisége 100 000 soros futásnál nincs mérve (R3); mérés után futásszintű összevonás.
- A terheléses (100 000 sor) és a valódi magyar exportfájlos (Windows-1250 / ISO-8859-2 megkülönböztetés) próba nem történt meg.
- Az `import.customers` flag bekapcsolása a pilot-telepítés lépése.
