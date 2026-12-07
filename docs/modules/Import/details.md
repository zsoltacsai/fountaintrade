# Import modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok (az `AGENTS.md` szabályainak teljes szövege a „Szabályok (kifejtve)” alatt). A rövid, kötelező rész: [`modules/Import/AGENTS.md`](../../../modules/Import/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md). A teljes terv: [`import-module-design.md`](../../import-module-design.md).

## Cél (az `AGENTS.md`-ből kiszervezve)

Általános adatimport-motor: feltöltés, oszlop-hozzárendelés, előnézet, próbafuttatás, sorba állított import, hibajelentés. A motor nem ismer entitást és nem ír célmodul-táblát: a célmodul a Core `Contracts\Import\ImportTarget` szerződést valósítja meg, és `core.import.targets` taggel regisztrálja. Célpontok: `customers` (I1), `suppliers` (I3), `products` (I4), `stock` (I6) (a célmodulban élnek). Az I5 a futás visszavonását adja (`import.undo`, célpontonkénti `revert()`, ellenmozgás készletnél), az I6 mentett hozzárendelés-sablonokat. Az I2 az XLSX/XLS olvasót adja (`phpoffice/phpspreadsheet`, csak olvasás, egy lap, képlet nem fut le). Az I4 profil-motorja (`profiles/*.json`, `src/Profiles/`) a JutaSoft és az Axel Pro exportot a termék- és készlet-célpontra képezi le.

- **Szerződés-igények, állapot:** az I5 szerződésbővítése (`revert()`, `ImportChange`, `ImportRevertGuard`) az Architekt részéről megtörtént.

## Szabályok (kifejtve)

- Az Import nem hivatkozhat más modul táblájára, modelljére vagy szolgáltatására; csak a `ImportTarget` szerződésen át ír.
- Cellaérték nem kerül naplóba, auditba vagy főkönyvbe (csak kód, mezőnév, számláló, sha256); a hibajelentés minden cellát semlegesít (`CsvCell`).
- A sorfeladat a bérlőt a payloadból veszi (`TenantAware`); minden lekérdezés bérlő-szűrt, más bérlő futása 404.
- Munkafüzetet csak a `Reading\SpreadsheetFile` olvas, az `ArchiveGuard`/`OleGuard` után; az olvasó csak `ImportRunException`-t dobhat.
- Profil = deklaratív JSON (`profiles/`), szigorú betöltővel; a profil nem mellékcsatorna (a célpont ugyanazokat az ellenőrzéseket futtatja), pénzügyi számítás lebegőpont nélkül; új profil: JSON + `ProfileLabels` + hu/en fordítás + teszt.
- Visszavonás: csak a futás által létrehozott vagy módosított, azóta nem változott (ujjlenyomat) és nem hivatkozott rekordra, a célmodul szolgáltatásán át; a kihagyott sor nem töröl és nem ír felül; a készlet ellenmozgással megy vissza, negatívba nem.
- Új célpont új feature flaget kap (`import.<cél>`, alapból ki), és a célmodul a saját `import.target` és `import.issues.*` fordításait adja.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- **Szelet:** I1 (ügyfél-CSV), I3 (beszállító-CSV), I5 (visszavonás) és I6 (mentett hozzárendelés-sablonok), az I4 termék-célpontja a Catalog mai mezőire és a profil-motor két profillal (JutaSoft, Axel Pro; lásd „Profilok”), az I6 induló készlet és az I2 (XLSX/XLS olvasó). A motor általános (nem ismer entitást); a célpontok: `customers` (`Customers\Import\CustomerImportTarget`), `products` (`Catalog\Import\ProductImportTarget`, részletek és döntések: Catalog `details.md`), `suppliers` (`Purchasing\Import\SupplierImportTarget`, jog `purchasing.manage`, flag `import.suppliers`, az Üzlet csomagtól) és `stock` (`Inventory\Import\StockImportTarget`; részletek: Inventory `details.md` „Import: induló készlet”). A célpontok flagjei függetlenek (`import.customers`, `import.products`, `import.suppliers`, `import.stock`); az Import útvonalai az `import.available` middleware-rel addig elérhetők, amíg legalább egy célpont flagje be van kapcsolva, a célpont-specifikus hívások a saját flagjét és jogosultságát kérik; a célpont-választó csak a látható célpontokat adja (flag, csomag és jogosultság szerint).
  A fájl formátuma (`import_runs.format`: `csv`, `xlsx`, `xls`) csak az olvasót választja ki; a hozzárendelés, az előnézet, a próbafuttatás és az indítás minden formátumnál ugyanaz.
- **Folyamat:** feltöltés (`uploaded`) → hozzárendelés mentése (`mapped`) → ellenőrzés (`validating` → `validated` / `validation_failed`) → opcionális próbafuttatás (`dry_running` → `dry_run_done`) → indítás (`queued` → `running` → `completed` / `completed_with_errors` / `failed` / `cancelled`); a nem indított futás 24 óra után, a befejezett fájl 7 nap után `expired`. Az indítás csak akkor megy, ha a hozzárendelés és a beállítások hash-e egyezik az utoljára ellenőrzöttel (`revalidate_required` különben).
- **Visszavonás (I5, `import.undo` flag és jogosultság):** a `completed`, `completed_with_errors`, `failed`, `cancelled` és `partially_reverted` állapotú futás (`ImportStatus::canRevert()`: a megszakított vagy hibás futás már alkalmazott sorai is visszavonhatók), a lejárati ablakon (`import.undo_window_days`, 14 nap) belül, ha van még visszavonható (függő) változás; ha nincs, a kérés `422` (`revert_unavailable`), nem releváns állapotra `not_revertible`. Ha minden sor kimarad, az állapot `partially_reverted` (nem `reverted`). A `revert.available` jelző ugyanazt a feltételt adja, mint a `POST …/revert` engedélyezése (flag, `import.undo`, célpont-hozzáférés, függő változás), csak a felületen kényelmi jelzés; a szerver a kérésnél mindent újra ellenőriz. Az indítás `Reverting` állapotba tesz (a célpontonkénti kizárólagos zár alatt), és a `ProcessImportRun` a `revert` fázissal a `RunReverter`-t hívja. Alkalmazáskor, a sort író tranzakcióban, minden **létrehozott vagy módosított** sorról `import_run_changes` sor készül (`ImportChange`: művelet, entitás, a módosítás előtti állapot titkosítva, a mentett állapot HMAC-ujjlenyomata). A visszavonás a változásokat **fordított sorrendben**, soronként, saját tranzakcióban dolgozza fel, és a célpont `revert()` hívása dönt: `reverted` vagy `skipped` (ok: `record_missing`, `modified_since_import` (az entitás azóta változott, az ujjlenyomat nem egyezik), `record_in_use` (a létrehozott rekordra már hivatkozik más modul, az `ImportRevertGuard`-on át), `key_conflict`, `previous_value_invalid`, készletnél `insufficient_stock`, `location_inactive`, `invalid_movement`). A kihagyott sor **soha nem töröl és nem ír felül** semmit; a futás `reverted` (minden sor visszaállt), `partially_reverted` (van kihagyott), vagy ha semmi sem volt visszavonható, marad az eredeti állapotban. Újraindításnál a már feldolgozott változás (`revert_outcome`) kimarad, így nincs dupla visszaállítás. Az elakadt (`reverting`, a szívverés régebbi, mint `import.stalled_after_minutes`) visszavonást az `isStalled()` jelzi, és a `POST runs/{run}/resume` (`import.undo` jogosultsággal) a függő változásokon idempotensen folytatja (`import.run.revert_resumed` audit); a célpontot addig a zár tartja. A kihagyott sorok listája a felületen és `revert-report.csv`-ben (sorszám, kód, üzenet; cellaérték nincs). A fájl törlése, a lejárat és a `ft:import:prune` nem érinti a visszavonhatóságot a lejáratig; a lejárt vagy nem aktív futás változásait a `ft:import:prune` törli.
- **Célpontonkénti visszavonás:** `customers` (létrehozott ügyfél törlése a `CustomerDeletion`-nel, ha nincs hivatkozás, pl. eladás; módosítottnál a módosult mezők visszaírása), `suppliers` (`SupplierDeletion`; `PurchaseReferenceGuard`: átvétel hivatkozása), `products` (törlés a `ProductDeletion`-nel, ha nincs változata és hivatkozása; módosítottnál teljes korábbi állapot, `ProductWriter::restore`, vonalkód-ütközés `key_conflict`), `stock` (**ellenmozgás**: a bevételezett mennyiség ellentettje `Adjustment` mozgásként, jegyzettel és `importRunId`-val; nem megy negatívba, ilyenkor `insufficient_stock`). A hivatkozás-őrök: `Inventory\Import\StockReferenceGuard`, `Purchasing\Import\PurchaseReferenceGuard`, `Pos\Import\SaleReferenceGuard` (`ImportRevertGuard::TAG`).
- **Sablonok (I6):** a felhasználó a hozzárendelés után névvel **sablonként** mentheti a leképezést (`import_templates`: célpont, név, formátum, formátumbeállítások (kódolás, elválasztó, fejlécsor, lap), oszlop-**fejlécnevek** mezőnként, opciók); a sablont a célpont fejlécei szerint, a normalizált fejléc-egyezéssel oldja fel, így más sorrendű oszlopoknál is működik. Alkalmazás: a futás `show` kérésében a `template` paraméter a javaslatot cseréli; a mentett opciók csak a célpont érvényes értékeire érvényesek. Bérlőnként és célpontonként legfeljebb `import.max_templates` (50) sablon; a név bérlőn belül célpontonként egyedi (kisbetűs), azonos névre mentés felülír. Jogosultság: `import.run` és a célpont hozzáférése; a sablon bérlői (más bérlő nem látja). A profilok (I4) a fájlformátum-specifikus, kódban élő leképezések; a sablon felhasználói, fejléc-alapú, **nem** profil, és nem helyettesíti azt (a profil-feltöltés D18 szerint halasztott).
- **Fájlkezelés:** `s3` lemez (`import.disk`), kulcs `tenants/{bérlő}/imports/{futás}/source.{csv|xlsx|xls}`; méret, üres fájl, kiterjesztés és tartalom egyeztetése (CSV csak szöveg; XLSX csak ZIP + `[Content_Types].xml` + `xl/workbook.xml`; XLS csak OLE2 `Workbook`/`Book` folyammal), oszlop-, sor- és cellakorlát, cellahossz-korlát; a CSV beolvasáskor `php://temp`-be, a munkafüzet 0600-as ideiglenes fájlba másolódik, amelyet a `close()` töröl.
- **Munkafüzet (I2):** `phpoffice/phpspreadsheet` 5.12.0 (fix verzió), `Reading\SpreadsheetFile` mögött; csak olvasás (`setReadDataOnly(true)`, üres cella nincs), képlet **nem** értékelődik ki (`getOldCalculatedValue()`, a hívás nem számol), külső hivatkozás, makró, kép, beágyazott objektum és diagram nem töltődik be. Csak egy lap: a feltöltéskor az első látható, nem üres lap (az `import_runs.sheet`), a látható lapok listája az `import_runs.sheets` json-ban; rejtett (`hidden`, `veryHidden`) lap nem választható (`sheet_unavailable`). A lap a hozzárendelés mentésével váltható, és a `mapping_hash` része (váltás után újra kell ellenőrizni). Az olvasás ablakos (a `read()` egy ablaknyi sort tölt be, az ablak a `import.spreadsheet.window_cells` cellaszámból adódik), így a memória nem a teljes lapmérettel nő; az ablakonkénti újraolvasás miatt a nagy munkafüzet lassabb, mint a CSV.
- **Cellatípusok (I2):** a szám cella lebegőpontos alakból egész/szöveg alakra normalizálódik (`5997412751154.0` → `5997412751154`, 15 értékes jegy, soha nem exponenciális); a szöveg cella változatlan marad (vezető nullák, `=`/`+`/`-`/`@` kezdet is). A szám cellák jelölve vannak (`SourceRow` `numeric` tömbje): a `Decimal` mező a pontot mindig tizedesjelnek veszi (nem ezres elválasztónak), a `Date` mező a munkafüzet dátumrendszere szerint (1900 vagy 1904, a `SourceRow` `date1904` jelzője) értelmezi a sorszámot. A `readDataOnly` miatt a dátum formátumú cella az előnézetben sorszámként látszik; dátum mezőnek hozzárendelve helyes dátum lesz. Logikai cella `TRUE`/`FALSE`, hibacella (`#N/A`) üres. A **11–14 jegyű szám cella** szöveg mezőben `possible_lost_leading_zeros` figyelmeztetést kap (az érték változatlanul kerül be, nincs találgatásos kitöltés); a képlet cella `formula_cell` figyelmeztetést.
- **Munkafüzet-biztonság (I2):** `FileSniffer::workbook()` (tartalom–kiterjesztés), `ArchiveGuard` (XLSX: legfeljebb 200 bejegyzés, bejegyzésenként 64 MB, összesen 200 MB, 1 MB fölött legfeljebb 100:1 tömörítési arány, útvonal-bejárás/abszolút/Windows-útvonal és ismétlődő név tiltva, titkosított bejegyzés `encrypted_file`; a deklarált méreten túl a tényleges kicsomagolt bájtokat is számolja), `OleGuard` (XLS: az OLE2 fejléc, a FAT/DIFAT/mini-FAT láncok és a könyvtárbejegyzések ellenőrzése, mielőtt a könyvtár olvasná; a PhpSpreadsheet `OLERead` sérült fejlécnél több GB-ot próbált lefoglalni, ezt a fuzz-teszt találta), `XmlScanner` (a könyvtár elutasít minden `<!ENTITY`-t; XXE és „billion laughs” teszttel igazolva, nincs hálózati kérés és fájlolvasás), idő- (`import.spreadsheet.max_seconds`) és memóriaplafon (`max_memory_bytes`: a beolvasás kezdetéhez képest mért memórianövekedés, az ablakok között ellenőrizve; nem a folyamat abszolút mérete, így a nagy tesztfolyamat vagy egy hosszú életű folyamat nem buktatja el a kis fájlt). Makrós (`.xlsm`, `vbaProject.bin`, `macroEnabled` tartalomtípus), jelszóval védett, hibás vagy csonka fájl elutasítva; minden olvasói kivétel `file_unreadable` kóddá fordul.
- **Guard-ítélet gyorsítótára (I2):** az `ArchiveGuard` / `OleGuard` teljes ellenőrzése futásonként egyszer fut: a sikeres ítélet a gyorsítótárban van (`import:archive-verdict:{futás}:{source_sha256}` kulcson, `import.file_retention_days` napig), így az előnézetet adó `GET import.runs.show` és az ismételt megnyitások nem futtatják újra; a hash a kulcsban van, ezért más tartalomra (más sha256) nem érvényes. Sikertelen ítéletet nem tárolunk (a feltöltés ilyenkor már elutasított).
- **Korlát (I2): globális állapot.** A PhpSpreadsheet `Date::setExcelCalendar()` folyamat-szintű (statikus) állapot: az olvasó minden ablak után visszaállítja 1900-ra, és a munkafüzet naptárát a `SourceRow::$date1904` viszi tovább. Ez egy kérést/sorfeladatot kiszolgáló PHP-FPM és `queue:work` alatt biztonságos; **tartósan futó, kérések közt állapotot megőrző futtató (Octane, RoadRunner, Swoole) alatt nem biztonságos**, mert két párhuzamos olvasás felülírhatná egymás naptárát. A projekt php-fpm + nginx; ilyen futtatóra váltás előtt az olvasót folyamat-izoláltan (külön folyamat vagy zárolt szakasz) kell futtatni.
- **Kódolás (csak CSV):** BOM → UTF-8 érvényesség → Windows-1250 (alapértelmezett az érvénytelen UTF-8-ra) / ISO-8859-2 heurisztika; UTF-16 BOM-mal. A felületről felülbírálható (kódolás, elválasztó, fejlécsor).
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
| D7 | A CSV saját olvasóval; az XLSX és az XLS (I2) a `phpoffice/phpspreadsheet` 5.12.0 csomaggal (jóváhagyva az orchestrátor által, Zsolt megbízásából; MIT, PHP ^8.2 → a 8.5-ön fut, `composer audit` tiszta, a függőségei: `composer/pcre`, `maennchen/zipstream-php`, `markbaker/complex`, `markbaker/matrix`, `phpoffice/wmf`). Eltérés a javasolt streamelő megoldástól: az XLS-hez ez az egyetlen olvasó, ezért mindkét formátum ugyanazzal megy, ablakos olvasással. A választás indokai és a kockázatok: lásd az I2 naplóbejegyzést. |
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
| P1 (I4 profil) | A profil deklaratív JSON (`modules/Import/profiles/`), szigorú betöltővel (ismeretlen kulcs, rossz típus, ismeretlen oszlop- vagy opcióhivatkozás: `InvalidProfile`; a betöltés lusta: a hibás profilfájlt a `ProfileRepository` naplózza (`import.profile_invalid`) és kihagyja, a többi profil és az Import oldalai működnek, a hibás profil nem kínálódik fel, kérése `profile_unavailable` 422; a hibát a profil-tesztek (`ProfileLoaderTest`, `ProfileRepository::assertValid()`) a CI-ben megfogják); nincs admin feltöltő (D18 halasztva). |
| P2 | A profil nem mellékcsatorna: sorszabályok a nyers cellákon (elrendezés, összesítő, helyőrző), rekordszabályok az épített rekordon a hozzárendelés és az érték-elemzés után; a célpont ugyanazokat az ellenőrzéseket futtatja, a felhasználó a javasolt hozzárendelést szerkesztheti. |
| P3 | Felismerés: minden kötelező oszlop megtalálható a lap első 20 sorában (normalizált fejléc); csak felajánlás, megerősítéssel. A választott profil fejlécsora a futás `header_row`-ja. |
| P4 | A futás rögzíti a profil kulcsát és verzióját; a változott verzió `profile_outdated` (újramentés). A profil része a `mapping_hash`-nek. |
| P5 | Pénzügyi számítás lebegőpont nélkül (`VatDerivation`, skálázott egészek); az ÁFA-kulcs levezetése szigorú (27/18/5, tűrés 1 pénzegység), eltérés sorhiba, nincs találgatás. |
| P6 | JutaSoft: a bruttó `Egys.ár` és a nettó `Besz.ár` a megfelelő bruttó/nettó mezőbe megy; a `Bizomány` nem saját készlet, nem importáljuk; `AJT`/`KAH` nincs hozzárendelve (`unknown_vat_rate`). |
| P7 | Axel Pro: ÁFA oszlop nincs, a kulcs a hányadosból jön; üres cikkszámnál a vonalkód az azonosító (`sku_from_barcode`); csak HUF. |
| P8 | A raktár a készlet-importnál feltöltési paraméter (`default_location` opció, bérlő aktív telephelyei); a `StockImportTarget` additív bővítése: `barcode` mező, a cikkszám már nem kötelező önmagában, új természetes kulcs `(barcode, location)`; nulla mennyiség kimarad, a negatív az Inventory szabálya. |
| P9 | A kimaradt sorok (összesítő, helyőrző, nulla mennyiség) számlálóként látszanak a `file_issues`-ban, nem sorhibaként. |
| P10 | Nincs új jogosultság, feature flag, throttle-változás és NAV-hívás; a `import.run.started` audit a profilkulcsot és -verziót is viszi. |
| D24 (I5) | Visszavonás csak az `import.undo` flaggel (alapból ki) és jogosultsággal (Tulajdonos, Vezető) érhető el, a célpont saját jogosultsága és flagje mellett. A változás-rögzítés is csak aktív flagnél történik: ami a flag bekapcsolása előtt futott, nem visszavonható. Új throttle nincs (`import-process`, `import-download`). |
| D25 (I5) | A „előtte” állapot titkosítva (`encrypted:array`) és csak a módosított mezőkre (termék: teljes állapot) tárolódik; a későbbi szerkesztés felismerése az `app.key`-ből képzett HMAC-ujjlenyomattal történik, így sima szöveges személyes adat nem kerül az Import táblájába. Az ablak (`expires_at`) a futás lezárásakor indul. |
| D26 (I5) | A célpontot a visszavonás szempontjából a célmodul valósítja meg (`ImportTarget::revert()`), a modulközi hivatkozásokat az `ImportRevertGuard` tagelt szerződés őrzi; a törlés csak ezek után történik, a célmodul meglévő törlési szolgáltatásával (esemény és audit megmarad). A készlet nem törlődik, hanem ellenmozgás rögzül. |
| D27 (I6) | A „mező szerinti profil” tervezett kiterjedése a mentett hozzárendelés-sablon: oszlopfejléc-alapú, bérlői, felhasználó által mentett; új profil mintafájl nélkül nem készül, a profil adminisztrációs feltöltése halasztott (D18). Az `AJT`/`KAH` ÁFA-jelölés továbbra sincs hozzárendelve (`unknown_vat_rate`), a tulajdonos megerősítéséig. |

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
| 33 | XLSX és XLS munkafüzet (Axel-szerkezet: üres első lap, lebegőpontos kód cellák) | feltöltés, hozzárendelés, ellenőrzés, próbafuttatás, indítás | az első nem üres látható lap, a kódok egész szövegként, a vevők létrejönnek | Teszt (`ImportSpreadsheetFlowTest`, `SpreadsheetReadingTest`) |
| 34 | rejtett vagy ismeretlen lap | lap választása | 422 `sheet_unavailable`, a futás nem változik | Teszt (`ImportSpreadsheetFlowTest`) |
| 35 | makrós, jelszavas, csonka, zip-bombás, tartalmában eltérő munkafüzet | feltöltés | 422 a megfelelő kóddal, nem keletkezik futás | Teszt (`ImportSpreadsheetFlowTest`, `SpreadsheetSecurityTest`) |
| 36 | XXE, „billion laughs”, külső entitás a munkafüzet XML-jében | olvasás | `file_unreadable`, nincs hálózati kérés és fájlolvasás | Teszt (`SpreadsheetSecurityTest`) |
| 37 | 11–14 jegyű szám cella szöveg mezőben | ellenőrzés | `possible_lost_leading_zeros` figyelmeztetés, az érték változatlan | Teszt (`ImportSpreadsheetFlowTest`) |
| 38 | véletlenszerűen sérített XLSX és XLS | olvasás | csak `ImportRunException`, soha összeomlás | Teszt (`SpreadsheetSecurityTest`, determinisztikus) |
| 39 | JutaSoft raktárkészlet-lista XLSX (előszó-sorok, fejléc a 10. sorban, összesítő sorok) | feltöltés, profil felismerése és alkalmazása, ellenőrzés, indítás | a fejlécsor és a hozzárendelés javasolt, az összesítő és a helyőrző sorok kimaradnak (nem hiba, számolva), a bruttó ár nettóra számolódik, a bizomány nem kerül be, `AJT`/`KAH` sorhiba | Teszt (`ImportProfilesFlowTest`, `ProfileRuntimeTest`, `ProfileDetectorTest`) |
| 40 | Axel Pro XLS (`Munka2` lap, lebegőpontos kódok, nincs ÁFA oszlop) | profil alkalmazása, ellenőrzés, indítás | az ÁFA a hányadosból, vonalkód-azonosító üres cikkszámnál, eltérő hányados / nem HUF / ismétlődő és hiányzó vonalkód sorhiba, a vezető nulla gyanúja figyelmeztetés | Teszt (`ImportProfilesFlowTest`, `VatDerivationTest`) |
| 41 | a profil nem illik a fájlhoz, ismeretlen vagy a célponthoz nem illő profil, mentés után módosult profil | mentés / feltöltés / ellenőrzés | `profile_mismatch` / `profile_unavailable` / `profile_outdated` 422 vagy hibás ellenőrzés | Teszt (`ImportProfilesFlowTest`) |
| 42 | készlet-célpont profillal, raktár kiválasztva | ellenőrzés, indítás | a raktár nélkül `location_required`; nulla mennyiség kimarad; a vonalkód azonosít; a negatív mennyiség hiba; a bizomány nem könyvelődik | Teszt (`ImportProfilesFlowTest`, `StockImportTargetTest`) |
| 43 | a felhasználó módosítja a profil javasolta hozzárendelést | mentés, ellenőrzés | a módosítás érvényesül (a profil nem mellékcsatorna), a sorszabályok megmaradnak | Teszt (`ImportProfilesFlowTest`) |
| 44 | másik bérlő | a futás profiljával hív | 404 | Teszt (`ImportProfilesFlowTest`) |
| 45a | a bruttó/nettó ár több ÁFA-kulcshoz is illik (alacsony árak) | ellenőrzés, indítás | `vat_rate_ambiguous` sorhiba, a sor nem kerül be (ÁFA-kulcs nélküli termék csak a nulla–nulla árú sorból lehet) | Teszt (`ImportProfilesFlowTest`, `VatDerivationTest`) |
| 45 | 5000 soros JutaSoft XLSX és Axel Pro XLS | a teljes folyamat | szakaszosan lefut, minden sor létrejön | Mérés (`ImportProfilesPerformanceTest`, `IMPORT_PERF_REPORT=1`, alapból kihagyva) |


## Profilok (I4: JutaSoft, Axel Pro)

A profil **deklaratív leírás** (`modules/Import/profiles/*.json`, a tárban, verziózva, tesztelve; nincs feltöltő felület, az az Admin modul utáni külön döntés, D18). Egy profil a forrásprogram egy exportját írja le: formátum, fejléc-ujjlenyomat, célpontonkénti oszlop-hozzárendelés, sorszabályok és rekordszabályok. A profil **nem mellékcsatorna**: a hozzárendelést a felhasználó a profil alkalmazása után is szerkesztheti, az eredmény ugyanazokon az ellenőrzéseken megy át (`ColumnMapper`, `ValueParser`, a célpont `plan()`/`apply()`), mint a kézi hozzárendelés; a profil csak előkészíti a hozzárendelést és kiszűri a nem adatsorokat.

- **Kiválasztás és felismerés.** Feltöltéskor választható profil (`profile` mező, a lista a célpontra és a formátumra szűrt), vagy automatikus felismerés: a `ProfileDetector` a lap első 20 sorában keresi azt a fejlécsort, amelyben a profil **minden kötelező oszlopa** megtalálható (a fejléc-összehasonlítás ékezet-, kis-/nagybetű- és szóköz-független, `HeaderNormalizer`). A felismert profilt a felület **felajánlja** („Profil használata”), magától nem alkalmazza. A választott profil fejlécsora (`header_row`) az előnézetet és a hozzárendelést a megfelelő sorra állítja; ha a profil nem illik a fájlhoz (hiányzó kötelező oszlop), a felület figyelmeztet, a mentés `profile_mismatch` hibával tér vissza.
- **Verziózás.** A futás rögzíti a profil kulcsát és verzióját (`import_runs.profile`, `profile_version`; bővítő migráció, nullable). A profil `version` mezője a fájl tartalmi változásánál nő; ha a mentés óta változott, az ellenőrzés `profile_outdated` hibát ad, és a hozzárendelést újra kell menteni. A profil és a verzió része a `mapping_hash`-nek, tehát módosítás után újra kell ellenőrizni.
- **Betöltési szabályok.** A betöltő a profil belső hivatkozásait ellenőrzi: a célpont-opció értéke az ott deklarált értékek egyike, az opcióértékek és -kulcsok egyediek, a `leading_zero_lengths` mezői a célpont hozzárendelt mezői, a levezetett (`derive_vat_rate`) mező nem lehet oszlopból hozzárendelt, a verzió 1–65535 (a `profile_version` oszlop tartománya). A profil és a **tényleges célpont** egyezését az `ImportProfile::declaredBy()` ellenőrzi (a hozzárendelt és levezetett mezők a célpont `fields()` listájában, a célpont-opciók a célpont vagy a profil opciói között, érvényes értékkel): eltérésnél a feltöltés és a mentés `profile_unavailable`, az ellenőrzés `profile_outdated`; a csomagolt profilokat teszt (`ImportProfilesFlowTest`) vetíti a valódi célpontokra.
- **Sorszabályok (`row_rules`, nyers cellákon):** `summary` (összesítő sor: a JutaSoftnál üres vonalkód és „Eladási érték … ÁFA” a névben), `placeholder` (JutaSoft: 1–8 jegyű vonalkód egyenlő a kóddal, készlet, bizomány és árak nulla; opció `skip_placeholder_rows`, alapból `on`), és hibaszabály (`action: fail`, Axel: nem HUF pénznem → `unsupported_currency`). A kimaradt sorok száma okonként a `file_issues`-ban (`profile_skipped_*`, szám, **nem hiba**) és összesítve az `import_runs.rows_profile_skipped` számlálóban van (bővítő oszlop); az összegzés „A profil kihagyta” kártyája mutatja, így `rows_total` = új + frissített + változatlan + kihagyott + hibás + a profil által kihagyott.
- **Rekordszabályok (`record_rules`, az épített rekordon, a `ValueParser` után):** `drop_short_digits` (a 4 számjegynél rövidebb vonalkód nem vonalkód: eldobja, `profile_barcode_ignored` figyelmeztetéssel), `skip_when_zero` (nulla mennyiség a készlet-célpontnál kimarad, `profile_skipped_zero_quantity`), `derive_vat_rate` (ÁFA-kulcs a bruttó/nettó hányadosból, lásd lent). A `leading_zero_lengths` a `possible_lost_leading_zeros` figyelmeztetést a profil szerinti hosszokra szűkíti (Axel: 11–12 jegy).
- **Pénzügyi szabály: nincs lebegőpontos számítás.** A `VatDerivation` skálázott egész számokkal (4 tizedes) dolgozik; a jelöltek 27, 18, 5 %, a tűrés 1 pénzegység. Egyetlen kulcs illik → az ÁFA-kód; egy sem → `vat_ratio_mismatch`, több is (alacsony árak, a tűrés átfed) → `vat_rate_ambiguous`, mindkettő **sorhiba** (soha nem találgat; ÁFA-kulcs nélküli termék csak a nulla–nulla árú sorból kerülhet be); nulla nettó és bruttó ár → `vat_rate_underivable` figyelmeztetés, a termék ÁFA-kulcs nélkül kerül be.
- **Készlet-célpont.** A raktár **feltöltési paraméter**, nem oszlop: a `default_location` opció (az Inventory `StockImportTarget` adja, a bérlő aktív telephelyei), amelyet a hozzárendelés oldalon kell kiválasztani; nélküle `location_required`. A sor `location` cellája, ha van, erősebb. A nulla mennyiség kimarad, a negatív az Inventory szabálya szerint `quantity_negative` hiba. A cikkszám üres vagy hiányzó esetén a vonalkód azonosít (`ProductCatalog::findByBarcode`), a cikkszám erősebb.
- **Nyelv és jog.** Minden profil- és opciónév hu+en (`import::profiles.*`, `ProfileLabels` jegyzék), az új kódok az `import::issues.*` alatt. Nincs új jogosultság és nincs új feature flag (a profilok a célpontok flagjei mögött élnek); a `import.run.started` audit a `profile` és `profile_version` mezőt is viszi (cellaérték nincs benne).

### JutaSoft: „Raktárkészlet lista” (XLSX, `jutasoft_stock_list`)

- Szerkezet: 8 előszó-sor, üres sor, fejléc a 10. sorban, üres sor, adatsorok, a végén összesítő sorok („Eladási érték 5% / 18% / 27% / AJT / KAH-os ÁFA”).
- Hozzárendelés (termék): `Kód` → cikkszám, `Megnevezés` → név, `Vonalkód` → vonalkód, `Másodlagos vonalkódok` → további vonalkódok, `M.Egys` → mértékegység (`DB` → `pcs`), `Egys.ár` → **bruttó** eladási ár, `Besz.ár` → **nettó** beszerzési ár, `ÁFA%` → ÁFA-kulcs (`27%`, `18%`, `5%`). Készlet-célpont: `Kód`/`Vonalkód` → termék, `Készlet` → mennyiség.
- A `Bizomány` oszlop **nem saját készlet**, soha nem kerül be. A vonalkód szöveg (a vezető nulla megmarad); a hamis (ellenőrzőszám-hibás) vonalkód `barcode_checksum` sorhiba, ahogy a kézi importnál.
- **Ismert korlát:** az `AJT` (alanyi adómentes) és `KAH` (különleges adómentes) ÁFA-jelölés **nincs hozzárendelve** ÁFA-kódhoz: `unknown_vat_rate` sorhiba marad, amíg a tulajdonos nem dönt a megfeleltetésről (ezt itt nem találgatjuk).

### Axel Pro: termék export (XLS/XLSX, `axelpro_product_export`)

- Szerkezet: az adat a `Munka2` lapon (a `Munka1` üres), az 1. sor a fejléc; a lap felismerése az első látható, nem üres lap (I2).
- Hozzárendelés (termék): `Cikkszám` → cikkszám (90%-ban üres, ilyenkor a **vonalkód az azonosító**: `sku_from_barcode=on`), `Megnevezés` → név (nem egyedi), `Vonalkód`, `Mértékegység` (`db` → `pcs`, `m`, `cs` változatlan szövegként), `Nettó Eladási ár`, `Bruttó Eladási ár`, `Nettó Beszerzési ár`. **ÁFA oszlop nincs**: a kulcs a bruttó/nettó hányadosból vezetődik le (fent). Készlet-célpont: `Cikkszám` vagy `Vonalkód` → termék, `Készlet` → mennyiség.
- A lebegőpontos cikkszám/vonalkód cella egész szövegként olvasódik (I2). A 11–12 jegyű vonalkód elveszíthette a vezető nulláját: `possible_lost_leading_zeros` figyelmeztetés (az érték változatlan). A 2–3 jegyű érték nem vonalkód (`profile_barcode_ignored`).
- Üres vagy ismétlődő vonalkód: `required_missing` / `duplicate_barcode_in_file` sorhiba; negatív készlet a készlet-célpontnál `quantity_negative`; a 0 nettó eladási árú sor ÁFA-kulcs nélkül, `vat_rate_underivable` figyelmeztetéssel kerül be.
- Csak HUF árak (a pénznem oszlop más értékénél `unsupported_currency`).

### Teljesítmény (mérve)

Szintetikus, 5000 soros fájlok, a teljes folyamat (feltöltés, hozzárendelés mentése, ellenőrzés, indítás; a sor szinkron, MariaDB teszt-adatbázis Dockerben, helyi gép, **a mérés alatt egy PHPStan-futás is terhelte a gépet**, tehát az abszolút idők felső becslések):

| Fájl | Ellenőrzés | Indítás (írás) | Memória-csúcs |
|---|---|---|---|
| JutaSoft XLSX, 5000 sor, profillal | 76,9 s | 109,4 s | 190 MB |
| Axel Pro XLS, 5000 sor, profillal | 71,2 s | 118,4 s | 196 MB |
| ugyanennyi sor CSV-ben, profil nélkül (összehasonlítás) | 73,3 s | 103,2 s | 190 MB |

A profil rétege (soronkénti szabály-kiértékelés, ÁFA-levezetés) a mérés zaján belül nem lassít a profil nélküli importhoz képest; az idő nagy része a soronkénti termékírásból (audit, esemény) és a 200 soros szakaszok főkönyvéből adódik, és a memória nem nő a sorok számával. A mérés `ImportProfilesPerformanceTest` (csoport: `performance`), alapból kihagyva: `IMPORT_PERF_REPORT=1`-gyel futtatható (`docker compose run --rm -e IMPORT_PERF_REPORT=1 test php artisan test --filter=ImportProfilesPerformanceTest`). A valódi fájlok 3644 és 4973 soros, tehát hasonló nagyságrend; a valódi tartalommal nem mértük.

### Nem kipróbált (ismert korlátok)

- **Valódi ügyfélfájl nem volt:** a két profil a tulajdonostól kapott minta **szerkezetleírására** és szintetikus, kitalált adatokra épülő fixture-ökre támaszkodik (`BuildsProfileFixtures`); valódi ügyfél-export (főleg a JutaSoft XLSX és az Axel Pro XLS) még nem futott át rajta. Az első valódi fájl után a profilok `version` mezőjét emelve javítandók.
- A valódi fájlok mérete (3644 és 4973 sor) szintetikus 5000 soros fájlokkal volt mérve, nem a valódi tartalommal.
- Az `AJT` / `KAH` ÁFA-jelölés megfeleltetése (fent), a nem HUF pénznem (Axel), a JutaSoft `Utolsó eladás` / `Bevét.dátuma` oszlopai (nem importáljuk), a `Szállító` oszlop (nincs cikk–beszállító kapcsolat), az Axel `Csoport` (kategória-megfeleltetés külön döntés) és a JutaSoft/Axel **CSV** exportja (nem része ennek a szeletnek) nincs kezelve.
- Új profil felvétele kód- (JSON + `ProfileLabels` + fordítás + teszt) feladat; a profilok adminisztrációs feltöltése halasztott (D18).

## Nyilvános szerződések

- A modul nem ad ki saját szerződést. A célpont-szerződés a Core-ban él: `FountainTrade\Core\Contracts\Import\ImportTarget` (`TAG = 'core.import.targets'`; `key()`, `module()`, `requiredPermission()`, `featureFlag()`, `fields()`, `options()`, `naturalKeys()`, `plan(ImportRecord, ImportContext): ImportPlan`, `apply(ImportRecord, ImportContext): ImportResult`, `revert(ImportChange, ImportContext): RevertResult`). I5-től: `ImportChange` (rögzített változás, `fingerprint()` és `matches()`), `RevertResult` / `RevertOutcome`, `ImportResult::$change`, `ImportMode::Revert`, valamint az `ImportRevertGuard` (`TAG = 'core.import.revert_guards'`, `isReferenced(string $target, int $entityId): bool`) és az őröket összefogó `ImportRevertGuards`.
- A célmodul fordítási kötelezettsége: `<modul>::import.target` (a célpont neve), a mezők és opciók `labelKey`-ei, és a saját `<modul>::import.issues.<kód>` üzenetei; az általános kódok az `import::issues.*` alatt vannak.

## Kiadott események

- Nincs. A célmodul eseményei viszik az `importRunId` mezőt (Customers: `CustomerCreated`, `CustomerUpdated`); a visszavonás a célmodul meglévő eseményeit küldi (törlés: `CustomerDeleted`, `SupplierDeleted`, `ProductDeleted`; visszaállítás: `...Updated`; készlet: `StockChanged`), szintén `importRunId`-val.
- Audit: `import.run.revert_started`, `import.run.revert_resumed`, `import.run.reverted` (számlálók), `import.run.revert_failed`, `import.template.saved`, `import.template.deleted`.

## Figyelt események

- Nincs.

## Beállításkulcsok

- `config/import.php`: `disk` (`s3`), `max_file_bytes`, `max_rows`, `max_columns`, `max_cells` (sor × oszlop, munkafüzetnél), `max_cell_length`, `chunk_size`, `preview_rows`, `upload_retention_hours`, `file_retention_days`, `ledger_retention_days`, `stalled_after_minutes`, `problems_per_page`, `require_clean_blocking_warnings` (figyelmeztetés-kódok, amelyeket az `error_policy=require_clean` hibaként kezel és az indítást `blocking_warnings_present` (422) hibával tiltja; ma: `quantity_separator_ambiguous`); `archive.*` (`max_entries`, `max_entry_bytes`, `max_total_bytes`, `max_ratio`), `spreadsheet.*` (`window_cells`, `max_seconds`, `max_memory_bytes`).
- `undo_window_days` (14), `max_templates` (50).
- Feature flagek: `import.customers`, `import.products`, `import.suppliers`, `import.stock`, `import.undo` (alapból ki).

## Táblák

- Előtag: `import_`.
- `import_runs`: futás (célpont, állapot, fázis, létrehozó, nyelv, fájlmetaadat, `format`, `sheet` és `sheets` (munkafüzet; bővítő migráció, nullable), `profile` és `profile_version` (I4 profil; bővítő migráció, nullable), `source_sha256`, hozzárendelés és opciók json, `mapping_hash`, `validated_hash`, számlálók, `cancel_requested_at`, `heartbeat_at`, időbélyegek, `file_expires_at`); egyedi `(tenant_id, id)`.
- `import_run_rows`: főkönyv (`run_id`, `phase`, `row_number`, `outcome`, `entity_id`, `key_hmac`, `has_warning`, `issues` json); egyedi `(run_id, phase, row_number)`, összetett idegen kulcs az `import_runs`-ra. Az `issues` csak kódot, mezőnevet és súlyt tartalmaz; a `key_hmac` az `app.key`-ből származtatott HMAC, nem visszafejthető kulcs.

- `import_run_changes` (I5): rögzített változás (`tenant_id`, `run_id`, `row_number`, `entity_id`, `action` (`created`/`updated`), `before` (titkosított json), `after_hash`, `expires_at`, `reverted_at`, `revert_outcome`, `revert_reason`); egyedi `(run_id, row_number)`, összetett idegen kulcs az `import_runs`-ra. Az `import_runs` új oszlopai: `rows_reverted`, `rows_revert_skipped`, `reverted_by`, `revert_started_at`, `reverted_at`. Bővítő migrációk.
- `import_templates` (I6): lásd a „Sablonok” pontot; egyedi `(tenant_id, target, name_key)`.

## Jogosultsági mátrix

| Művelet | Tulajdonos | Vezető | Pénztáros | Könyvelő |
|---|---|---|---|---|
| futások listázása és megnyitása (`import.view`) | szabad | szabad | tilos | tilos |
| feltöltés, hozzárendelés, ellenőrzés, próbafuttatás, indítás, megszakítás, jelentés, fájltörlés, sablon mentése és törlése (`import.run`) | szabad | szabad | tilos | tilos |
| futás visszavonása és a visszavonási jelentés (`import.undo`) | szabad | szabad | tilos | tilos |

Az `import.run` mellé a célpont jogosultsága is kell (vevőnél `customers.manage`).

## Nyitott feladatok

- További profilok mintafájlonként (I6, minta a tulajdonostól), a profilok adminisztrációs feltöltése (D18, Admin 2.3 után). I7: külső API-k, csak a felmérés készült el: [`import-api-survey.md`](../../import-api-survey.md).
- I5: a visszavonás böngészős végigjátszása és a nagy futás (10 000+ változás) időmérése nem történt meg; az `import.undo` flag bekapcsolása a pilot-telepítés lépése; a termék soft delete nincs, a törlés végleges (a visszavonás csak hivatkozás nélküli rekordot töröl).
- D16: a `CsvCell` közös Core segédbe költöztetése és a Reports CSV-exportjának átállítása (Architekt, külön PR).
- A soronkénti audit mennyisége 100 000 soros futásnál nincs mérve (R3); mérés után futásszintű összevonás.
- A terheléses (100 000 sor) és a valódi magyar exportfájlos (Windows-1250 / ISO-8859-2 megkülönböztetés) próba nem történt meg.
- Az `import.customers` flag bekapcsolása a pilot-telepítés lépése.
