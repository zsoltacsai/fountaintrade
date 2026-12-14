# Import modul: megvalósítási terv

Állapot: tervezet, 2026-12-05. **Jóváhagyásra vár:** Zsolt (a 13. pont „Zsolt” döntései) és az Architekt (a „Architekt” döntései és a 6. pont szerződései). Kód nem készült; a 6. pont interfész-vázlata tervezési eszköz, nem implementáció.

Megvalósítási állapot (2026-12-07): az I1 (ügyfél-CSV, motor) kész; az I4 termék-célpontja a Catalog mezőire (cikkszám, név, típus, kategória, leírás, aktív; a kereskedelmi szelet után vonalkód, további vonalkódok, mértékegység, nettó/bruttó eladási ár, beszerzési ár, ÁFA-kulcs; `import.products`) elkészült; az I4 profil-motorja és a két profil (JutaSoft „Raktárkészlet lista” XLSX, Axel Pro termék export XLS/XLSX, termék és induló készlet célpontra) szintén (`modules/Import/profiles/*.json`, valódi ügyfélfájl nélkül, szintetikus mintával tesztelve); a márka nélkül. A részletek és a döntések: [`modules/Import/details.md`](modules/Import/details.md) és [`modules/Catalog/details.md`](modules/Catalog/details.md). Az **I5** (futás visszavonása: `import.undo`, `ImportTarget::revert()`, ellenmozgás készletnél, hivatkozás-őrök) és az **I6** mentett hozzárendelés-sablonjai elkészültek (`import_run_changes`, `import_templates`); az **I7** csak felmérés: [`import-api-survey.md`](import-api-survey.md). Az `AJT`/`KAH` ÁFA-jelölés továbbra sincs hozzárendelve.

A terv forrásai: [`fountaintrade-plan.md`](fountaintrade-plan.md) 15., 16. (3. és 10. szakasz), 19. („Ügyfél- és beszállító-import”, „Termékadat-import a magyar számlázó- és ügyviteli programokból”) és 20. pontja; a [`definition-of-done.md`](definition-of-done.md); a Catalog, Customers és Purchasing modul `details.md` fájlja (a „Nyitott feladatok” alatt szerepel az Import írási szerződés-igénye vagy a tömeges import; az Inventory `details.md` fájlja csak a szerződéseit adja, Import-tétel nincs benne); a `ft-tenancy`, `ft-security`, `ft-i18n`, `ft-migrations`, `ft-permissions`, `ft-feature-flags`, `ft-module-boundaries` és `ft-testing` skill.

## 1. Összefoglaló

- Az Import modul **általános motor**: feltöltés, oszlop-hozzárendelés, előnézet, próbaimport, sorfeladatként futó import, hibajelentés, takarítás. A motor nem ismeri az ügyfelet, a terméket vagy a beszállítót; ezeket az érintett modulok **célpontként (`ImportTarget`)** adják, a saját szabályaikkal és a saját írási útjukkal.
- Az Import **nem ír más modul táblájába, és nem hív más modul osztályát** a Core szerződésein kívül. A célpont-szerződés a Core `Contracts\Import` névterébe kerül (Architekt), a célpontot a saját modul valósítja meg (Customers, Purchasing, Catalog, később Inventory).
- **Első szelet (javaslat): az ügyfélimport CSV-ből**, mert a Customers modul adatmodellje ma teljes a terv ügyfélmezőihez, a termék ma még csak cikkszámot, nevet, leírást, aktív jelzőt és kategóriát tárol (nincs vonalkód, ár, ÁFA-kulcs, márka, mértékegység, készletbetöltés), tehát egy mostani termékimport alig adna használható eredményt (3.3 pont).
- Az idempotencia a természetes kulcson (ügyfél: adószám, majd e-mail; beszállító: adószám, majd név; termék: vonalkód, majd cikkszám) és a „változatlan” sorok felismerésén alapul: ugyanaz a fájl kétszer nem duplikál, a másodiktól nem lesz módosítás, esemény vagy audit.
- A személyes adat a feltöltött fájlban és a visszavonási pillanatképben van; mindkettő rövid megőrzésű, privát, bérlőre szűrt tárolóban él. A sorhibák táblája, az audit és a napló **értéket nem tartalmaz**.
- 21 nyitott döntés van (13. pont), mindegyiknél javasolt alapértékkel; **a D20 (kulcs-normalizálás tárolása) az I1 indulása előtti feltétel**.

## 2. Kiindulás: mi van ma a 2.0-ban

| Modul | Mit tárol ma | Írási út | Természetes kulcs az adatbázisban | Megjegyzés az importhoz |
|---|---|---|---|---|
| Customers (`customers_customers`) | név, típus, e-mail, telefon, adószám, ország, irsz., város, cím, megjegyzés, aktív | a vezérlő és a `Http\Requests` (`StoreCustomerRequest`, `UpdateCustomerRequest`, `NormalizesCustomerInput`); `Services` alatt csak a `CustomerDeletion` van | nincs egyedi kulcs; index: `(tenant_id, name)`, `(tenant_id, email)`; adószámra nincs index | az e-mail kisbetűsre normalizált, az adószám csak trimmelt; a `CustomerDirectory` olvasási szerződés van (`CustomerDirectory`), írási nincs |
| Purchasing (`purchasing_suppliers`) | név, adószám, e-mail, telefon, ország, irsz., város, cím, megjegyzés, aktív | vezérlő és `Http\Requests` (`Store`/`UpdateSupplierRequest`, `NormalizesSupplierInput`); nincs `Services` mappa | nincs egyedi kulcs; index: `(tenant_id, name)` | `SupplierDirectory` csak olvas; a Purchasing csomag az Üzlet és Prémium (és Barát) csomagban érhető el (terv 5. pont) |
| Catalog (`catalog_products`) | cikkszám (`sku`, bérlőn belül egyedi), név, típus, leírás, aktív, kategória | vezérlő és `Http\Requests`; `Services` alatt csak a `ProductDeletion` van | `(tenant_id, sku)` egyedi | `ProductCatalog` csak olvas; vonalkód, márka, ár, ÁFA-kulcs, mértékegység, kép nincs (a „Nyitott feladatok”-ban szerepel a vonalkód, a kép, az ártörténet) |
| Inventory | telephelyek, készletszintek, készletmozgások | `StockLedger::record(StockMovementInput)` (írási szerződés van) | – | okok: `Receipt`, `Issue`, `Adjustment`; a negatívba menő mozgás hiba; induló készlet külön oknak nincs helye |

Következmények:

1. A „validáció ugyanaz, mint a kézi felületen” feltétel ma **nem teljesíthető szerződésen át**: a szabályok a `Http\Requests` osztályokban élnek, az Import pedig nem hívhat `App\Http` vagy `Http` alatti osztályt. Minden célpont-modulnak ki kell vonnia a validációt és az írást egy modulon belüli szolgáltatásba (pl. `CustomerWriter`), amelyet a vezérlő és az import is hív.
2. Egyik célmodul sem egyedi a természetes kulcson (a termék kivételével), így az egyeztetés kétértelmű lehet (két vevő ugyanazzal az e-maillel). Az Import ezt **hibaként jelzi, és nem találgat** (`ambiguous_match`).
3. A termék `products` korlátját (Start 2 000, Üzlet 20 000, Prémium 100 000; terv 5. pont) ma egyetlen modul sem ellenőrzi létrehozáskor (`Entitlements::assertWithinLimit` csak a Core-ban szerepel). Az importnál a korlátot az előnézetnek jeleznie kell; a kikényszerítés a Catalog saját feladata (4. szelet előfeltétele).
4. Az import-v1 (terv 15. pont, `fountaintrade:import-v1`) **külön eszköz**: azonosítókat, számlaszám-sorozatokat, tokeneket és egyenlegeket visz át egy 1.x telepítésből. Nem használja ezt a motort, és ez a motor nem helyettesíti.

## 3. Hatókör és szeletelés

### 3.1 Célpontok és mezők

| Célpont (`key`) | A terv szerinti mezők | Ma importálható | Hiányzik a célmodulból (nem importálható, amíg nincs) |
|---|---|---|---|
| `customers` | név, cím, adószám, e-mail, telefon, pont, összes költés | név, típus, e-mail, telefon, adószám, ország, irsz., város, cím, megjegyzés, aktív | **pont** és **összes költés**: a Loyalty és a POS/Customers integráció (Customers „Nyitott feladatok”); a motor ezeket az oszlopokat figyelmeztetéssel kihagyja |
| `suppliers` | beszállító-törzs (név, adószám, elérhetőségek) | név, adószám, e-mail, telefon, ország, irsz., város, cím, megjegyzés, aktív | – |
| `products` | név, cikkszám, vonalkód (több), csoport, márka, mértékegység, ÁFA-kulcs, nettó és bruttó eladási ár, beszerzési ár, készlet telephelyenként, minimum készlet, beszállító, leírás, kép URL | cikkszám, név, leírás, aktív, csoport (kategória név szerint), terméktípus (alapértelmezett érték a futáson, mert a fájlban nincs) | vonalkód, márka, mértékegység, ÁFA-kulcs, ár, kép (Catalog); beszerzési ár és beszállító-kapcsolat (Purchasing/Catalog, nincs ilyen mező); készlet és minimum készlet (Inventory; a készlet külön célpont, lásd 3.4) |

A termékképet URL-ből tölteni **nem része** az első szeleteknek: a szerver által indított távoli letöltés SSRF- és visszaélési felület (8. pont), külön döntést kér.

### 3.2 Formátumok és forrásprogramok

- **Formátum:** a terv 19. pontja szerint minden célpontnál CSV, XLS és XLSX. A motor ezt egységesen kezeli (olvasó + kódolás-felismerés, 5. pont). **A terv nem mondja meg, melyik forrásprogram melyik formátumot adja**; ezt a tulajdonostól érkező valódi mintafájl dönti el, kitalálni nem lehet. A profilfájl (3.4, 4. szelet) rögzíti a programonkénti formátumot, kódolást és oszlopneveket, amikor a minta megvan.
- **Forrásprogramok** (csak ami a tervben szerepel):

| Program | Termék | Ügyfél | Beszállító | Állapot a tervben |
|---|---|---|---|---|
| Axel Pro | profil | – | – | az 1.x-ben megvan (`src/ImportProfiles.php`), változatlan viselkedéssel kell átvenni |
| JutaSoft | profil | – | – | az 1.x-ben megvan, regressziós mintafájllal együtt kell átvenni |
| Számlázz.hu | új, minta kell | „pl.” ügyfélexport, minta a tulajdonostól | a terv nem nevez forrást | termék- és tételexport, esetleg API (ellenőrizendő) |
| Billingo | új, minta kell | „pl.” ügyfélexport, minta a tulajdonostól | a terv nem nevez forrást | termékexport vagy API (ellenőrizendő) |
| Kulcs-Soft (Kulcs-Számla, Kulcs-Ügyvitel, Kulcs-Bolt) | új, minta kell | – | – | |
| Novitax | új, minta kell | – | – | |
| eKalmár, Infocentrum Számlázó | új, minta kell | – | – | |
| InnVoice, Native Számlázó | új, minta kell | – | – | készletkezeléssel is rendelkezik |

  A lista és a sorrend a pilot ügyfelektől kapott valódi exportfájlok szerint véglegesítendő; a mintafájlokat **Zsolt szerzi be**, és anonimizálva kerülnek a tesztek közé (terv 19. pont). Minta nélkül profil nem készül. Mintafájl nélkül is használható az **általános (profil nélküli) import** saját oszlop-hozzárendeléssel, és egy letölthető, fejléces minta-CSV a célpontonként.
- A külföldi országmodulok helyi számlázóinak profiljai (pl. SmartBill, Románia) az országmodullal együtt jönnek, nem ennek a tervnek a része.

### 3.3 Nem cél

- Közvetlen API-áthozatal (Billingo, Számlázz.hu) fájl helyett: a terv szerint csak ellenőrzés után, programonként; a motor úgy épül, hogy a sorforrás cserélhető legyen (`RowSource`, 4. pont), de ez a terv nem készíti el (7. szelet, 2.1 után).
- Az 1.x adatátvitel (`import-v1`), a nyugta- és számladat átvitele.
- Kép letöltése URL-ről; ügyfél-pontegyenleg és összes költés (a célmodul hiánya miatt).
- Összetett, egy fájlból több célpontot író „varázsló-import” (a termék + induló készlet **két egymás utáni futás** ugyanabból a fájlból; 13. pont D13).
- A feltöltött fájl szerkesztése a felületen; ütemezett vagy ismétlődő import.

### 3.4 Szeletek

| Szelet | Tartalom | Függ tőle | Felelős (terv 20. pont) | Feature flag |
|---|---|---|---|---|
| **I0** | Core `Contracts\Import` (`ImportTarget` és értékobjektumok), tag-alapú regisztráció, szerződéses tesztalap, a limiterek (`import-*`) és a Core csomag-modullistája | – | Architekt | – |
| **I1** | Import modulváz, motor (feltöltés, privát tárolás, CSV-olvasó UTF-8, Windows-1250 és ISO-8859-2, oszlop-hozzárendelés, előnézet, próbaimport, sorfeladat, állapot, hibajelentés, takarítás, jogosultság, audit, en/hu felület) **és a Customers célpont** (`CustomerWriter` kivonása, természetes kulcs keresés és indexek, `CustomerImportTarget`) | I0 | Catalog és Import ügynök a motorra; Customers ügynök a célpontra (két ág) | `import.customers` |
| **I2** | XLSX- és XLS-olvasó a biztonsági korlátokkal, lapválasztás, mentett oszlop-hozzárendelés (sablon) | I1; könyvtár-jóváhagyás (D7) | Import | (azonos) |
| **I3** | Beszállító célpont (`SupplierWriter`, kulcsok, index) | I1 | Import + Beszerzés | `import.suppliers` |
| **I4** | Termék célpont a ma meglévő mezőkre; profil-motor (`profiles/*.json`), Axel Pro és JutaSoft profil az 1.x specifikáció és a mintafájl alapján, automatikus profilfelismerés fejlécből | I1; Catalog `ProductWriter`; a JutaSoft mintafájl | Catalog és Import | `import.products` |
| **I5** | Visszavonás (ügyfél, beszállító, termék, induló készlet; a termék soft delete nélkül, végleges törléssel, csak hivatkozás nélkül, lásd D12) | I1, I3 | Import + célmodulok | `import.undo` |
| **I6** | Termékmező-bővítések a Catalog szeleteivel (vonalkód, ár, ÁFA-kulcs, márka, mértékegység), **Inventory induló készlet célpont**, további profilok mintafájlonként (Számlázz.hu, Billingo, Kulcs-Soft, Novitax, eKalmár és Infocentrum, InnVoice, Native) | Catalog és Inventory szeletek; mintafájlok | Catalog és Import; Inventory | `import.products` |
| **I7** | Közvetlen API-áthozatal (ha a programonkénti ellenőrzés engedi) | Invoicing provider modulok | később, 2.1 után | külön flag |

**Miért az ügyfélimport az első szelet (javaslat, D1):**

1. A Customers adatmodellje a terv minden ügyfélmezőjét tartalmazza, kivéve a pontot és az összes költést, amelyek más modul feladatai. A legkisebb szelet, amely **valódi felhasználót kiszolgál**: a Start csomagtól minden bérlő használhatja (vásárlói törzs minden csomagban van), és a pilot-átállásnál az ügyféllista a leggyakoribb első kérés.
2. Nem kell hozzá új Catalog- vagy Inventory-szelet; egyetlen célmodul, egyetlen szerződés.
3. A CSV-nél a legkisebb a biztonsági felület (nincs zip, XML); a motor lényegét (feltöltés, mapping, előnézet, próbaimport, sorfeladat, hibajelentés, idempotencia, audit, jogosultság, takarítás) ezen a legegyszerűbb formátumon lehet kipróbálni, majd az XLSX/XLS (I2) csak olvasót ad hozzá.
4. A termékimport értékes része (ár, ÁFA, vonalkód, készlet) a Catalog és Inventory későbbi szeletein múlik; ha most készülne, a motor mellett egy csonka célpontot kellene karbantartani. A szerződés (I0) viszont már most úgy készül, hogy a mezőlista a célponttól jön, így a Catalog új mezői az Importban **kódváltozás nélkül** megjelennek a hozzárendelésben.
5. Az Axel Pro és a JutaSoft profil az 1.x specifikációra és mintafájlra épül; a mintafájlok beszerzése Zsolt feladata, az idő addig nem blokkolja a motort.

Ha Zsolt a terméket tartja fontosabbnak, az I1 és I4 sorrendje felcserélhető, de a termék szelet a mai mezőkkel „csak cikkszám, név, leírás, kategória” importot ad.

## 4. Architektúra

- Modul: `modules/Import`, csomag `fountaintrade/module-import`, névtér `FountainTrade\Import`, tábla-előtag `import_`, `requires`: csak `core` (`^2.0`). Felvétele a `ft-module-scaffold` és a `docs/module-system.md` szerint; a `docs/module-overview.md` sora a modul létrejöttekor kerül be.
- **Függőségi irány:** az Import csak a Core `Contracts`-át és `Events`-ét használja. A célmodulok (Customers, Purchasing, Catalog, Inventory) szintén csak a Core `Contracts\Import` névterét használják. Így nincs modul-ciklus (az Inventory a Catalogra épül, a Catalog nem hívhatja az Inventoryt), és új célpont (pl. induló készlet, árlista) az Import módosítása nélkül jön.
- **Regisztráció:** a célmodul providere a `ImportTarget` megvalósítást a Core által rögzített taggel (`ImportTarget::TAG`) jelöli meg a konténerben; az Import `TargetRegistry` osztálya a tagelt példányokat gyűjti. Egy célpont **csak akkor látszik**, ha (a) a bérlő csomagjában a célpont modulja engedélyezett (`Entitlements::hasModule`), (b) a célpont feature flagje aktív (`Core\Contracts\Features\FeatureFlags`), és (c) a felhasználónak megvan az `import.run` **és** a célpont `requiredPermission()` jogosultsága (pl. `customers.manage`).
- A motor összetevői (mind az Import modulban):

| Összetevő | Feladat |
|---|---|
| `Upload` | feltöltés ellenőrzése (méret, kiterjesztés, tartalom-azonosítás), mentés a privát `s3` lemezre a rendszer adta néven, SHA-256 |
| `RowSource` (interfész) és olvasók: `CsvRowSource`, `XlsxRowSource`, `XlsRowSource` | a fájl streamelt soraiként adja a cellákat; az API-forrás később ugyanezt valósítja meg |
| `EncodingDetector` | BOM, UTF-8 érvényesség, Windows-1250 és ISO-8859-2 jelölt; a felhasználó felülbírálhatja |
| `ValueParser` | cella → kanonikus skalár a mezőtípus szerint (tizedesvessző, ezres elválasztó, `Ft`-jel, dátumformák, logikai értékek); pénz csak decimális szövegként, lebegőpontos szám nincs |
| `ColumnMapper`, `ImportTemplate` | fejléc → mező hozzárendelés, automatikus javaslat (a célpont által adott fejléc-változatok, később a profil), mentett sablon |
| `Validator` (előnézet) | soronként `ImportTarget::plan()`, osztályozás és sorhibák |
| `ProcessImportChunk` (sorfeladat) | a sorok feldolgozása szakaszonként, `ImportTarget::apply()`, a sor-főkönyv írása |
| `RunProgress`, `ErrorReport`, `Pruner` | előrehaladás, hibajelentés letöltése, lejárt fájlok és pillanatképek törlése |

- A motor semmilyen célpont-specifikus szabályt nem tartalmaz (kulcsképzés, validáció, írás): ezek a célponté.

## 5. Folyamat

### 5.1 Állapotok

```
feltöltve → hozzárendelve → ellenőrzés alatt → ellenőrizve ─┬→ próbaimport alatt → próbaimport kész ─┐
                                    └→ ellenőrzés sikertelen   └────────────────────────────────────────┤
                                                                                                    sorban → fut → kész
                                                                                                                  → kész hibákkal
                                                                                                                  → sikertelen
                                                                                                                  → megszakítva
kész / kész hibákkal / megszakítva → visszavonás alatt → visszavonva (részben visszavonva)
(bármely, indítás előtti állapot) → lejárt (a fájl törlődött)
```

Kódban angol kulcsok (`uploaded`, `mapped`, `validating`, `validated`, `validation_failed`, `dry_running`, `dry_run_done`, `queued`, `running`, `completed`, `completed_with_errors`, `failed`, `cancelled`, `reverting`, `reverted`, `partially_reverted`, `expired`), a felületen fordítási kulcsból.

### 5.2 Lépések

1. **Feltöltés.** A célpont kiválasztása után a fájl a kérésben csak mentésre és a gyors ellenőrzésekre kerül (méret, kiterjesztés és tartalom egyezése, nem üres); a feldolgozás sorfeladatban fut. Hely: `tenants/{tenant_id}/imports/{run_id}/source.{ext}` a privát `s3` lemezen; a fájlnevet a rendszer adja, az eredeti név csak a lista megjelenítésére, hosszra vágva és vezérlőkarakterek nélkül tárolódik. Ugyanaz a SHA-256 ugyanarra a célpontra korábban már lefutott → a felület jelzi („ezt a fájlt <dátum> már importáltad”), de nem tiltja.
2. **Oszlop-hozzárendelés.** A fájl első 20 sorának előnézete (a fájlból, **nem tárolva**), a felismert kódolás és elválasztó felülbírálható (az XLSX-nél a lap), a fejlécsor kiválasztható. A célpont `fields()` listájából a mezők automatikus javaslatot kapnak a fejléc alapján; a felhasználó átállíthatja, kihagyhatja az oszlopot. Futásszintű beállítások: `on_existing` (`update` alapértelmezett, vagy `skip`: csak új rekord), `empty_value` (`ignore` alapértelmezett: az üres cella nem töröl; vagy `clear`), `error_policy` (`skip_invalid` alapértelmezett, vagy `require_clean`), a célpont saját beállításai (pl. az alapértelmezett vevőtípus, ha a fájlban nincs). A hozzárendelés **mentett sablonként** elmenthető (bérlőnként, célpontonként egyedi névvel), és később betölthető; a sablon a fejléc-nevekre hivatkozik, nem oszlopindexre.
3. **Előnézet és validáció** (sorfeladat). Végigmegy a fájlon: soronként `ImportTarget::plan()` (csak olvas), az eredmény: **új, frissül, változatlan, kihagyva, hibás** és figyelmeztetések. Fájlszinten: ismeretlen oszlop, hiányzó kötelező oszlop, fájlon belüli kulcs-duplikáció (`duplicate_key_in_file`: az első sor érvényes, a többi hiba), a termékkorlát túllépése (`limit_exceeded`, ahol releváns). A felület az összesítőt és a problémás sorok lapozható, szűrhető listáját mutatja; az egyes sorhibákban **mezőnév és hibakód** van, a cellaérték nincs.
4. **Próbaimport** (szárazfutás; sorfeladat). Ugyanaz a ciklus, mint a végleges, de az `apply()` `ImportMode::DryRun` módban: a célpont a **valódi írási útvonalat** futtatja egy tranzakcióban, majd visszagörgeti; esemény és audit nem keletkezik, a visszagörgetés elfedi az `afterCommit` eseményeket. Ez fogja meg azt, amit az előnézet nem láthat (adatbázis-szintű ütközés, kulcsütközés versenyhelyzetben, korlát). Ajánlott, nem kötelező.
5. **Indítás.** Feltétele: az utolsó előnézet **ugyanarra a fájlra (SHA-256) és ugyanarra a hozzárendelésre (hash)** készült, és nincs blokkoló fájlszintű hiba; `require_clean` esetén hibás sor sincs. Egy bérlőben célpontonként egyszerre egy futás lehet (bérlő-előtagos cache-zár: `tenant:{id}:import:{target}`, plusz az állapot ellenőrzése). A felület az indítás előtt kiírja: hány sor jön létre, frissül, marad ki.
6. **Végrehajtás** (sorfeladat). Szakaszok (alapérték 200 sor) **egymás után**, nem párhuzamosan (a kulcsütközések és a sorrend miatt). Soronként: `DB::transaction(apply() + a sor-főkönyv írása)`, tehát egy sor akkor és csak akkor van alkalmazva, ha az eredménye le van jegyezve; az események a külső tranzakció commitja után mennek ki (a Customers és a Catalog törlésének mintája szerint). A szakasz végén az előrehaladás (`current_row`, számlálók) frissül, és ellenőrzi a megszakítási kérést.
7. **Eredmény.** Számlálók (létrehozott, frissített, változatlan, kihagyott, hibás, figyelmeztetés), időtartam, a hibajelentés letöltése, a visszavonás gombja (ha a határidőn belül van), és a felhasználó értesítést kap (Core `NotificationCenter`).

### 5.3 Idempotencia és újrafuttathatóság

- **Sor szintjén:** `apply()` természetes kulcson upsert; ha a bejövő, normalizált mezők megegyeznek a mentett értékekkel, az eredmény `Unchanged`: nincs írás, `updated_at` változatlan, nincs esemény, nincs audit. Ugyanaz a fájl kétszer tehát másodszor csak „változatlant” ad.
- **Futás szintjén:** a sor-főkönyv (`import_run_rows`) `(run_id, row_number)` egyedi; a sorfeladat újraindulásakor (hiba, `--tries`, fürtleállás) a már lezárt sorokat átugorja. A feladat adatot nem hordoz, csak a `run_id`-t (a bérlőt a Core `TenantQueuePropagator`-a viszi).
- **Elakadt futás:** ha a `running` állapotú futás 15 percig nem frissít előrehaladást, az ütemezett takarítás `stalled` jelzést ír, és a felületen „Folytatás” gomb jelenik meg (a következő lezáratlan sortól).
- **Kulcsok** (célpontonként, prioritási sorrendben; a célpont `naturalKeys()` listája):
  - ügyfél: **adószám** (normalizálva: szóköz és kötőjel nélkül, nagybetűvel), ha nincs, **e-mail** (kisbetűs);
  - beszállító: **adószám**, ha nincs, **név** (normalizált: kis- és nagybetű, ismétlődő szóköz nem számít);
  - termék: **vonalkód**, majd **cikkszám** (a terv szerint). A vonalkód a Catalogban ma nincs, addig csak a cikkszám.
  - **A kulcsok normalizált értéke tárolt és indexelt** (D20): a keresés soha nem függvényt alkalmaz az oszlopon; ahol az oszlop rendezési szabálya lazább a kulcs-azonosságnál (név, e-mail), az index jelölteket ad, a végső egyezést a célpont dönti el.
- **Kétértelmű találat** (több meglévő rekord ugyanarra a kulcsra) → `ambiguous_match` hiba, a sor kimarad; ha az adószám és az e-mail két különböző rekordra mutat → `key_conflict`. **Kulcs nélküli sor** (nincs adószám és e-mail): alapértelmezés szerint `missing_key` hiba; futásszintű opcióval a név + irányítószám + város + cím normalizált összetett kulcsa használható tartalék kulcsként (D10), amelyet a felület figyelmeztetéssel jelöl.
- **Frissítés szemantikája:** csak a hozzárendelt mezők íródnak; a nem hozzárendelt mezők, és (alapból) az üres cellák érintetlenek; az `active` csak akkor változik, ha hozzá van rendelve.

### 5.4 Hibakezelés

- **Soronkénti hiba nem állítja meg a futást** (`skip_invalid`), a sor `failed` eredményt kap hibakóddal; az infrastruktúra-hiba (tároló nem elérhető, a célpont nem elérhető) a futást `failed` állapotba viszi `failure_code`-dal (`storage_unavailable`, `target_unavailable`, `internal`), a kivétel szövege **nem** tárolódik és nem megy a kliensnek (`ft-security`); a részletek a naplóban vannak, érték nélkül.
- **Hibajelentés:** a `GET` útvonal egy CSV-t streamel (UTF-8 BOM-mal és pontosvesszővel, hogy a magyar Excel helyesen nyissa): sorszám, mező, hibakód, a felhasználó nyelvén írt üzenet, majd az eredeti sor értékei. Az eredeti értékeket **a megőrzött forrásfájlból olvassa ki a letöltéskor**; ha a fájl már törlődött, a jelentés csak sorszámot, mezőt, kódot és üzenetet ad. A kimeneti cellák CSV-injekció ellen semlegesítettek (8. pont).
- **Megszakítás:** a `cancel_requested_at` jelzést a szakaszhatáron veszi észre; a már alkalmazott sorok megmaradnak (visszavonhatók, ha a visszavonás elérhető).

### 5.5 Visszavonás (I5)

- Csak a **visszavonási ablakban** (alapérték 14 nap a futás végétől) és csak az `import.undo` jogosultsággal, a célpont `requiredPermission()` jogosultságával együtt.
- A főkönyv soronként rögzíti a műveletet (`created`/`updated`) és az `import_run_changes` táblában az érintett mezők **előző értékét** (titkosított cast), a módosítás utáni hash-sel.
- `ImportTarget::revert()`: **létrehozott** rekordot csak akkor töröl, ha azóta nem módosult (a hash egyezik) és nincs rá hivatkozás (a célpont dönti el); **frissített** rekordnál visszaírja az előző értéket, ha a rekord azóta nem módosult. Ami nem vonható vissza, `skipped` okkal a jelentésbe kerül; az eredmény `reverted` vagy `partially_reverted`.
- **Eltérés (D12, döntve 2026-12-07):** a termék visszavonása **megvalósult**, a soft delete hiánya miatt **végleges törléssel**, és csak olyan rekordra, amelyre nincs hivatkozás (nincs változata, készletszintje vagy -mozgása, átvételi vagy eladási (visszáru-) sora; az őrök: `ImportRevertGuard`). Hivatkozott termék kimarad (`record_in_use`). Ha a Catalog soft delete-et vezet be, ezt a döntést felül kell vizsgálni (a visszavonás akkor archivált állapotba tegyen). Az induló készlet visszavonása nem törlés, hanem ellentétes előjelű `Adjustment` mozgás (a főkönyv hozzáfűzés-alapú).
- A visszavonás maga is auditált és sorfeladat.

## 6. Szerződés-igények (Architekt)

Ez a pont a Catalog, Customers és Purchasing „Szerződés-igények” és „Nyitott feladatok” tételeinek kidolgozása. A szerződés a `Contracts` felülete: **a változtatás az Architekt hatásköre**; a DoD P15 kivétele a funkció saját PR-jében is megengedi, ha a „Szerződésváltozás” szakasz felsorolja és a QA átnézi.

### 6.1 Javasolt megoldás (D2): közös `ImportTarget` a Core-ban, a célmodul valósítja meg

Alternatíva: modulonként külön írási szerződés (`Customers\Contracts\CustomerWriter` stb.), amelyet az Import adapterei hívnak. Hátrány: az Import minden célmodult ismerne (modul-függőség, új célpont = Import-módosítás), és a három szerződés alakja szétcsúszna. A javasolt megoldásnál az Import nem függ egyik célmodultól sem, és a szerződéses tesztek egy közös alaposztályból származnak.

Vázlat (a `FountainTrade\Core\Contracts\Import` névtérben; a pontos aláírásokat az Architekt véglegesíti):

```php
interface ImportTarget
{
    public const string TAG = 'core.import.targets';

    public function key(): string;

    public function module(): string;

    public function requiredPermission(): string;

    public function featureFlag(): string;

    /** @return list<ImportField> */
    public function fields(): array;

    /** @return list<list<string>> a kulcskészletek prioritási sorrendben */
    public function naturalKeys(): array;

    public function plan(ImportRecord $record, ImportContext $context): ImportPlan;

    public function apply(ImportRecord $record, ImportContext $context): ImportResult;

    public function revert(ImportChange $change, ImportContext $context): RevertResult;
}
```

Értékobjektumok (mind a Core `Contracts\Import` alatt):

| Típus | Tartalom |
|---|---|
| `ImportField` | `key`, `labelKey` (fordítási kulcs), `type` (`ImportFieldType`: szöveg, egész, decimális, logikai, dátum, felsorolás, e-mail, országkód), `required`, `maxLength`, `enumValues`, `aliases` (fejléc-változatok hu és en nyelven, az automatikus javaslathoz), `isKey` |
| `ImportRecord` | `rowNumber`, `values` (mezőkulcs → kanonikus skalár vagy `null`; az Import az `ValueParser`-rel előállítja) |
| `ImportContext` | `runId`, `actorId`, `mode` (`ImportMode`: `Plan`, `DryRun`, `Apply`), `options` (`on_existing`, `empty_value`, célpont-opciók); a bérlő a `TenantContext`-ből jön |
| `ImportPlan` | `action` (`ImportAction`: `Create`, `Update`, `Unchanged`, `Skip`, `Invalid`), `entityId`, `changedFields`, `issues` |
| `ImportResult` | `outcome` (`ImportOutcome`: `Created`, `Updated`, `Unchanged`, `Skipped`, `Failed`), `entityId`, `issues`, `change` (`ImportChange`: az előző érték az érintett mezőkre és a módosítás utáni hash; csak `Created`/`Updated` esetén) |
| `ImportIssue` | `code` (stabil kisbetűs kulcs), `field`, `severity` (`Error`, `Warning`), `params` (értéket **nem** tartalmazhat) |
| `ImportChange`, `RevertResult` | a visszavonás bemenete és eredménye (`Reverted`, `Skipped` okkal) |

Szabályok a szerződésre (az alaposztályú szerződéses teszt ezeket ellenőrzi, lásd 11. pont):

1. **Validációs azonosság:** a `plan()` és az `apply()` **ugyanazt a szabályrendszert** futtatja, mint a kézi felület. Ehhez a célmodul a szabályokat és a normalizálást (ma a `Http\Requests` osztályokban) modulon belüli osztályba vonja ki, amelyet a vezérlő és a célpont is használ. Teszt: ugyanazok az érvénytelen bemenetek a HTTP-felületen 422-t, a célponton `Invalid`/`Failed` eredményt adnak ugyanazokon a mezőkön.
2. **Ugyanaz az írási út:** az `apply()` a kézi felülettel azonos szolgáltatáson át ír (`CustomerWriter`, `SupplierWriter`, `ProductWriter`), így ugyanazok az események, ugyanaz az audit, ugyanaz a bérlő-szűrés érvényes. **Az `apply()` mindig saját tranzakcióban fut**; `DryRun` módban a végén visszagörgeti, és ekkor esemény és audit nem keletkezik.
3. **Idempotencia:** a változatlan bemenetre az eredmény `Unchanged`, mellékhatás nélkül.
4. **Nincs érték a hibában:** az `ImportIssue` és a naplózott kontextus nem tartalmaz cellaértéket, e-mailt, telefont, címet.
5. **Bérlő:** a célpont kizárólag a `TenantContext` bérlőjében dolgozik; kontextus nélkül `MissingTenantContext`.
6. **Esemény és audit:** a meglévő események (`CustomerCreated`/`Updated`, `SupplierCreated`/`Updated`, `ProductCreated`/`Updated`) változatlan név- és mezőkészlettel mennek ki; **új, opcionális, záró `importRunId` paramétert kapnak** (visszafelé kompatibilis), és a `toAuditContext()` ezt a futás azonosítójával együtt kiírja (D5). Az aktor a futást indító felhasználó (`ImportContext::actorId`), tehát az audit sor nem „rendszer” aktorú.

Tag-regisztráció: a célmodul providere `$this->app->tag([…ImportTarget::class], ImportTarget::TAG)` hívással regisztrál; a Core ennek ellenőrzésére a bootkor a kulcsütközést (két célpont ugyanazzal a `key()`-vel) hibaként kezeli.

### 6.2 Célmodulonkénti igények

| Modul | Teendő (a modul ügynökének ágán, a szerződés után) | Szerződés/Core-igény |
|---|---|---|
| **Customers** (I1) | `CustomerWriter`: létrehozás/módosítás a mai `Http\Requests` szabályaival és `NormalizesCustomerInput` normalizálásával; `CustomerImportTarget` (kulcsok: adószám, e-mail); **a kulcs normalizált értéke tárolt és indexelt (D20, az I1 indulása előtti feltétel):** a mai `NormalizesCustomerInput` az adószámot csak trimmeli, ha a normalizálás (szóköz és kötőjel nélkül, nagybetűvel) csak kereséskor történne, a nyers oszlopra tervezett index nem lenne használható (nem sargable), és a 100 000 soros futás táblaszkennel járna; ezért új, nullable `tax_number_key` oszlop (a megjelenített `tax_number` marad, ahogy a felhasználó megadta), amelyet a `CustomerWriter` **minden írásnál**, a kézi felületen is tölt, **index** `(tenant_id, tax_number_key)`, a meglévő sorok feltöltése backfill sorfeladattal (expand migráció, `ft-migrations`), a keresés a kulcs-oszlopra egyenlőséggel; az `(tenant_id, email)` index megvan, az e-mail tárolva kisbetűs; vevőtípus: ha nincs hozzárendelve, a futás alapértelmezése (Feltevés: nincs adószám → magánszemély; van adószám és az ország üres vagy `HU` → belföldi cég; ellenkező esetben a felhasználónak kell megadnia a típust, csendes következtetés nincs); jogosultság: `customers.manage`; flag: `import.customers` | a `CustomerDirectory` olvasási szerződése nem módosul |
| **Purchasing** (I3) | `SupplierWriter` a mai szabályokkal (`NormalizesSupplierInput`); `SupplierImportTarget` (kulcsok: adószám, név); **normalizált kulcs tárolva és indexelve (D20):** a `NormalizesSupplierInput` az adószámot csak trimmeli, ezért ugyanúgy nullable `tax_number_key` oszlop, `(tenant_id, tax_number_key)` index és backfill kell; a névnél a `(tenant_id, name)` index megvan, de az oszlop rendezési szabálya (`utf8mb4_unicode_ci`) kis- és nagybetű- és ékezet-érzéketlen (pl. „Kovács” = „Kovacs”), ezért a keresés az indexen **jelölteket** hoz, a célpont pedig a végső egyezést a normalizált (kisbetűsített, a belső szóközöket összevonó, ékezet-érzékeny) összehasonlítással dönti el; az ismétlődő szóközök összevonása az írásnál történik; jogosultság: `purchasing.manage`; a célpont csak a Purchasing modult engedélyező csomagban látszik (Üzlet és fölötte) | – |
| **Catalog** (I4) | `ProductWriter` (létrehozás/módosítás a mai szabályokkal); kategória keresése név szerint, **létrehozása csak akkor, ha a futás opciója engedi** (alapból hiba `unknown_category`); `ProductImportTarget` (kulcs: cikkszám; a `sku` ma trimmelve tárolt, és a `(tenant_id, sku)` egyedi index az `utf8mb4_unicode_ci` szabállyal azonosít, tehát a keresés az oszlopra egyenlőséggel sargable, és az import **ugyanazt az azonosságot** használja, mint az adatbázis egyedisége; ha a vonalkód bekerül, a Catalog szelete normalizált (csak számjegyes) értéket tároljon és indexeljen, D20); a terméktípus alapértelmezett értéke futásszintű opció (`finished_good` a javasolt, a fájlban nincs); a `products` csomagkorlát kikényszerítése létrehozáskor (`Entitlements::assertWithinLimit`), és a `plan()` jelezze a túllépést; jogosultság: `catalog.products.manage`; később minden új Catalog-mező (vonalkód, ár, ÁFA, márka, mértékegység) a `fields()` listába kerül | termékváltozat külön célpont lehet (I6 után), cikkszám-névtere külön |
| **Inventory** (I6) | **Megvalósult (I6, induló készlet CSV): `Inventory\Import\StockImportTarget`, a döntések az Inventory `details.md` „Import: induló készlet” szakaszában.** Eredeti terv: induló készlet célpont (`stock`): kulcs: terméknév/cikkszám + telephely; a **kívánt mennyiséget** kapja, és a különbözetet könyveli (`Adjustment`, vagy új `Opening` ok, D13), így az ismételt import nem növeli kétszer a készletet; a negatív készletet tiltó szabály (`InsufficientStock`) érvényes; jogosultság az Inventory saját kezelő jogosultsága | `StockMovementReason` bővítése (Architekt), ha az `Opening` ok kell |

### 6.3 Hatáskör-határok és kikényszerítésük

- **Az Import nem ír más modul táblájába.** Kikényszerítés: (a) a meglévő phpat szabály (`tests/Architecture/ModuleBoundaries.php`): modul csak más modul `Contracts` és `Events` névterét használhatja, így az Import más modul modelljét sem érheti el; (b) **új forrás-higiéniai teszt az Import modulban** (a `SourceHygieneTest` mintájára), amely az Import forrásában más modul tábla-előtagjára (`catalog_`, `customers_`, `purchasing_`, `inventory_`, …) hivatkozó nyers lekérdezést (`DB::table`, `DB::select`, nyers SQL) keres; (c) opcionális szigorítás, az Architekt döntésével: az Import a Core-on kívül más modul `Contracts`-át se használhassa (az általánosság védelmére). A `ModuleBoundaries.php` és a `phpstan.neon` szabályait csak az Architekt módosíthatja (DoD P4).
- A célmodul nem hív az Import modulba; az Import a Core szerződésén át találja meg.
- A **limiterek** (`import-upload`, `import-start`, `import-download`) a `app/Providers/RateLimitServiceProvider.php`-ban élnek (a meglévő limiterek helye), ezért az Architekt feladatai (I0).
- A **CSV-cella semlegesítő** segéd (8. pont) közös lehet a Reports CSV-exportjával; ha közös, a Core `Contracts`-ába kerül (D16), különben az Import saját osztálya.

## 7. Az Import saját táblái (`import_` előtag)

Minden tábla bérlői (`tenant_id` idegen kulcs `tenants`-re cascade-del, `BelongsToTenant`, az indexek `(tenant_id, …)` kezdetűek, kompozit idegen kulcsok a Catalog mintájára). A migrációk csak bővítők (expand), a modulban, időbélyeggel, `down()`-nal (`ft-migrations`). Új tábla: nincs contract lépés; a későbbi oszlopátnevezés/-törlés háromkiadásos.

| Tábla | Fő oszlopok | Megjegyzés |
|---|---|---|
| `import_runs` | `id`, `tenant_id`, `target` (`customers`/`suppliers`/`products`/…), `status`, `created_by`, `locale`, `original_name`, `source_path`, `source_size`, `source_sha256`, `format`, `encoding`, `delimiter`, `sheet`, `header_row`, `mapping` (json), `mapping_hash`, `template_id` (nullable), `options` (json), `rows_total`, `current_row`, `rows_created`, `rows_updated`, `rows_unchanged`, `rows_skipped`, `rows_failed`, `rows_warning`, `failure_code`, `cancel_requested_at`, `heartbeat_at`, `started_at`, `finished_at`, `file_expires_at`, `undo_expires_at`, időbélyegek | egyedi `(tenant_id, id)` a kompozit FK-khoz; index `(tenant_id, created_at)`, `(tenant_id, target, source_sha256)` |
| `import_run_rows` (főkönyv) | `tenant_id`, `run_id`, `row_number`, `outcome`, `entity_id` (nullable), `key_hmac` (nullable), `issues` (json: `[{code, field, severity}]`), időbélyeg | egyedi `(run_id, row_number)`; **nincs cellaérték**; a `key_hmac` a normalizált természetes kulcs HMAC-je (az `APP_KEY`-ből származtatott kulccsal, a `Core\Privacy` IP-hash mintájára), a fájlon belüli és futások közötti duplikáció felismerésére, nyers e-mail vagy adószám nélkül; megőrzés: alapérték 90 nap |
| `import_run_changes` (visszavonási pillanatkép) | `tenant_id`, `run_id`, `row_number`, `entity_id`, `action` (`created`/`updated`), `before` (`encrypted:array`), `after_hash`, `expires_at` | személyes adatot tartalmazhat → rövid megőrzés (a visszavonási ablak), külön tábla, hogy a törlés a főkönyvtől függetlenül menjen |
| `import_templates` | `tenant_id`, `target`, `name`, `format_options` (json: elválasztó, kódolás, fejlécsor, számformátum), `mapping` (json: mező → fejlécnév), `created_by`, időbélyegek | egyedi `(tenant_id, target, name)` |

A profilok (3.4, I4) **nem táblák**: a terv szerint adatfájlok (`modules/Import/profiles/*.json`: program, verzió, fejlécváltozatok, mezőpárosítás, számformátum, kódolás, ÁFA-kezelés). A rendszergazda általi feltöltés az Admin modul (2.3) után külön tábla, külön döntés (D18).

Mérethatás: egy 100 000 soros futás 100 000 főkönyvi sor; a 90 napos megőrzés és az `(tenant_id, …)` indexek miatt az `import_run_rows` a nagy táblák közé számít (terv 14. pont): a terheléses teszt (DoD R3) kapjon import-forgatókönyvet az I1 után.

## 8. Biztonság és adatvédelem

Szabályforrás: `ft-security`, `ft-tenancy`, a terv 4. és 7a. pontja.

### 8.1 Fájlkezelés

- **Korlátok** (alapértelmezés, D8; mind `config()`-ból): fájl legfeljebb 20 MB; legfeljebb 100 000 adatsor (a legnagyobb csomag termékkorlátja); legfeljebb 200 oszlop; cella legfeljebb 32 767 karakter (az Excel korlátja), a célpont mezőinek `maxLength` korlátja külön ellenőriz. A sorkorlát előzetes becslés nélkül is érvényes: a számláló a streamelt olvasás közben leállít (`too_many_rows`).
- **Tartalom-azonosítás:** a kiterjesztés és a tartalom (a fájl első bájtjai) egyezése kötelező (`.xlsx`: ZIP-aláírás; `.xls`: OLE2-aláírás; `.csv`: nincs bináris tartalom); eltérés → `format_mismatch`. A kliens által küldött MIME-típus nem megbízható. Makrós (`.xlsm`, `.xlsb`), jelszóval védett (titkosított OLE-konténer) és ismeretlen formátum elutasítva (`unsupported_format`, `file_encrypted`).
- **Tárolás:** csak privát `s3` lemez, `tenants/{tenant_id}/imports/{run_id}/source.{ext}`; nincs nyilvános URL; a letöltés (hibajelentés) alkalmazásútvonalon, jogosultság- és bérlő-ellenőrzéssel megy. A fájlnévbe, útvonalba felhasználói bemenet nem kerül (a `../` és a vezérlőkarakterek az eredeti névből is kiszűrve). A feltöltés a kérésben nem kerül értelmezésre: a **feldolgozás sorfeladatban** fut memória- és időkorláttal.
- **Streamelés:** a CSV és az XLSX olvasása soronként, a teljes fájl memóriába töltése nélkül.

### 8.2 CSV/XLSX-injekció (képlet-kezdő karakterek)

- Két irány van. **Bemenet:** a cella értéke szöveg, soha nem értékelődik ki; XLSX-ben a képletcella **gyorsítótárazott értéke** olvasódik, képlet nem fut, külső hivatkozás és makró figyelmen kívül marad; a képletre utaló cella `formula_cell` figyelmeztetést kap. A szöveges mezőben `=` vagy `@` (valamint tabulátor/kocsivissza) kezdetű érték `formula_like_value` figyelmeztetés; a `+` és `-` kezdetű érték a számok, telefonszámok (`+36…`) és a „-5% akció” jellegű nevek miatt nem hiba, csak a kimenetnél semlegesítendő. Az adat **eredeti tartalommal** mentődik (átírás adatvesztés lenne).
- **Kimenet:** a hibajelentés (és minden CSV/XLSX-export, amelyet a rendszer generál) cellái, ha `=`, `+`, `-`, `@`, tabulátor vagy kocsivissza karakterrel kezdődnek, elé kerül egy `'` jel (OWASP-ajánlás). Ez a Reports CSV-exportját is érinti: közös segéd (D16), a Reports saját teszttel.
- Mintafájl-teszt: képlet-kezdő értékek a bemenetben; a hibajelentésben semlegesítve jelennek meg.

### 8.3 Kódolás

- Felismerés sorrendje: BOM (UTF-8, UTF-16 LE/BE) → a teljes fájl érvényes-e UTF-8-ként → ha nem, Windows-1250 vagy ISO-8859-2 jelölt (a terv felsorolja mindkettőt; a magyar betűk kódolása a két készletben megegyezik, a különbség a `0x80–0x9F` tartományban van, ezért a felismerés heurisztika). A **felismert kódolás látszik és felülbírálható** a hozzárendelés lépésében, az előnézet erre újra feldolgozódik; a profil rögzítheti a kódolást. Érvénytelen bájtsorozat nem csendben cserélődik: `encoding_unreadable` hiba, ha a felhasználó által választott kódolás sem olvassa.
- Elválasztó: `;`, `,` és tabulátor közül a fejlécsor alapján javasolt (a magyar Excel `;`-t használ), felülbírálható; tizedesvessző és ezres elválasztó a `ValueParser`-ben.
- Az XLSX-nél a dátumot a munkafüzet saját dátumrendszere (1900/1904) szerint kell értelmezni; a szöveg típusú mezők (adószám, telefon, irányítószám) számcellája figyelmeztetést kap (`numeric_cell_in_text_field`), mert a kezdő nullák elveszhetnek.

### 8.4 XLSX/XLS támadási felületek (I2)

- **Zip-bomba:** az XLSX ZIP-fájl **kicsomagolás előtt** ellenőrződik a központi könyvtárból: bejegyzések száma (alapérték ≤ 200), egy bejegyzés kicsomagolt mérete és az összes kicsomagolt méret korlátja (alapérték ≤ 200 MB), tömörítési arány korlátja (alapérték ≤ 100:1), útvonal-bejárás (`..`, abszolút útvonal) elutasítva (`archive_unsafe`). A kicsomagolás streamelt, a korlátot olvasás közben is érvényesíti.
- **XXE és külső entitás:** az XML-feldolgozás külső entitások és hálózati betöltés nélkül (a választott könyvtár ezen tulajdonságát **teszttel kell igazolni**, nem a dokumentációja alapján elfogadni): a mintafájl-készlet tartalmaz XXE-t (`<!DOCTYPE … <!ENTITY … SYSTEM …>`) és „billion laughs” szerkezetet hordozó XLSX-et; elvárás: elutasítás vagy figyelmen kívül hagyás, hálózati kérés és fájlolvasás nélkül.
- **XLS (bináris):** régi, hibákra hajlamos formátum; csak olvasó módban, a sor- és méretkorláttal. Ha a választott könyvtár nem tud streamelni, a korlát alacsonyabb lehet (D7), vagy az I2-ben az XLS „mentsd el XLSX-ként/CSV-ként” útmutatással marad ki.
- **Külső hivatkozások, beágyazott objektumok, képek** figyelmen kívül maradnak. Rejtett lapok nem választhatók.
- **Függőség:** új csomag csak jóváhagyással vehető fel (Boost-irányelv: függőséget jóváhagyás nélkül nem változtatunk). Jelölt: a streamelő XLSX-olvasó (pl. OpenSpout) és az XLS-et is olvasó PhpSpreadsheet; **PHP 8.5-kompatibilitás, licenc, karbantartottság, XXE- és memóriaviselkedés felvétel előtt ellenőrizendő** (terv 18. pont mintájára). A CSV saját, PHP-folyamokra épülő olvasóval készül, mert a kódolás és az elválasztó kezelése amúgy is saját logika.

### 8.5 Távoli letöltés (kép URL)

A szerver által indított HTTP-letöltés (kép URL a termékimportban) SSRF, belső hálózat elérése és erőforrás-kimerítés kockázata. Nem része az I1–I6-nak; ha később bekerül: külön sorfeladat, engedélylista (csak `https`, publikus IP-címek, DNS-feloldás utáni ellenőrzéssel), méret- és időkorlát, tartalom-ellenőrzés, saját szelet és flag.

### 8.6 Személyes adatok: hol vannak, és meddig

| Hely | Tartalmaz személyes adatot? | Megőrzés | Megjegyzés |
|---|---|---|---|
| Forrásfájl (privát `s3`) | igen (ügyfélnél teljes sor) | feltöltetlen/nem indított: 24 óra; lezárt futás: 7 nap a befejezés után (D9); a felhasználó azonnal törölheti („Fájl törlése”) | automatikus takarítás: ütemezett parancs (javasolt név: `ft:import:prune`, a `ft:consent:prune` mintájára, bérlőnként futó ütemezéssel) |
| `import_run_changes.before` | igen (ügyfél) | a visszavonási ablak (14 nap); `encrypted` cast | az ablak után törlődik |
| `import_run_rows` | **nem** (kulcs-HMAC, kódok) | 90 nap | |
| `import_runs` | az eredeti fájlnév (ritkán nevet tartalmazhat) | a futás megőrzési ideje (D9) | a lista csak rövidítve és szűrve mutatja |
| Audit napló (`core_audit_logs`) | **nem** | a Core szerinti (`core_audit.retention_days`, 365) | a célmodul auditja a mai szabály szerint adatminimalizált (a Customers audit nem tartalmaz e-mailt, telefont, címet) |
| Alkalmazásnapló | **nem** | | az `App\Logging\SensitiveDataRedactor` kulcs-alapú takarása mellett sem kerül cellaérték a naplóba (a takarás nem érték-felismerés), a sorfeladat kivételszövege helyett kód |
| Sorfeladat-payload | **nem** (csak `run_id` és a bérlő) | | |
| Előnézet | a fájlból, kérésre olvasva, tárolás nélkül | – | |

- **Szerepek:** a személyes adat kezelője a bérlő, a platform adatfeldolgozó (terv 7a. szakasz: adatfeldolgozói szerződés sablon, megőrzési szabályok). Az import felületén rövid, jogi által jóváhagyott tájékoztatás jelenik meg („csak olyan személyes adatot tölts fel, amelynek kezelésére jogalapod van”); a szöveget a jogi átnézés adja; a feldolgozói viszonyt a nyilvános adatfeldolgozói szerződés oldala (`/dpa`) rögzíti, amelynek nyitott pontjai a [`legal-todo.md`](legal-todo.md)-ben vannak, és az import-funkció a szerződés tárgyába tartozó adatkörként ott jelezendő.
- **Törlési kérés (GDPR):** a Customers GDPR export- és törlés-szelete (a Customers „Nyitott feladatok” tétele) az Import visszavonási pillanatképeit és forrásfájljait is vegye számba; a 14 napos ablak és a 7 napos fájlmegőrzés miatt a visszamaradó kockázat korlátos, de a szeletnek ezt a hivatkozást fel kell vennie (nyitott pont a Customers felé).
- **Mentés és bérlői adatexport:** a `tenants/{id}/imports/…` ideiglenes fájlok kerüljenek ki a bérlői teljes adatexportból (terv 19. pont, „Bármikori teljes adatexport”); az üzemeltetési mentés a fájlokat ideiglenesként kezelje (D17: az objektumtár titkosítása a szolgáltató kiválasztásakor).
- A forrásfájl **tárolás közbeni titkosítása**: első körben a szolgáltatói objektumtár-titkosítás; alkalmazásszintű titkosítás nem része az első szeleteknek (D17).

### 8.7 Jogosultság, audit, szabályozás

- **Jogosultság:** minden kérésen szerveroldali ellenőrzés (Gate/Policy), a run mindig a bérlő saját futásai közül oldódik fel (idegen bérlő futása 404, nem 403, és a kérésben soha nem jön `tenant_id`). A céltípus `requiredPermission()` jogosultsága az `import.run` mellé kötelező: aki ügyfelet nem szerkeszthet, ügyfelet sem importálhat (9. pont).
- **Audit** (a Core audit naplóba, titok és személyes adat nélkül): `import.run.created` (feltöltés: célpont, formátum, méret, hash), `import.run.started`, `import.run.completed` (számlálók), `import.run.failed` (hibakód), `import.run.cancelled`, `import.run.reverted`, `import.template.saved`/`deleted`, `import.file.deleted` (kézi törlés és takarítás). Az aktor a felhasználó; a sorok szintű audit a célmodul eseményein át, a futás azonosítójával (D4, D5). A `docs/audit.md` „Naplózott műveletek” táblája az I1 PR-ben bővül.
- **Sebességkorlát** (javasolt alapértékek, a `RateLimitServiceProvider`-ben, 429-teszttel): `import-upload`: 10 feltöltés/óra felhasználónként és 30/óra bérlőnként; `import-start`: 10 indítás/óra felhasználónként; `import-download` (hibajelentés): 30/óra felhasználónként. Egy bérlőben célpontonként egyszerre egy aktív futás.
- **Hibaválasz:** a fájl- és validációs hibák a felhasználó nyelvén, kód alapján jelennek meg, belső részlet (útvonal, SQL, kivételszöveg) nem (`ErrorResponseTest` szellemében).
- **Tenant-izoláció a sorfeladatban:** a `TenantAware` terjesztésen át; a feladat a bérlőt a payloadból kapja, nem a munkamenetből; a modellek `BelongsToTenant`-ek; a fájlútban a bérlő azonosítója a bérlő-kontextusból jön.

## 9. Jogosultságok, csomag, feature flag

### 9.1 Új jogosultság-kulcsok (az Import `module.json` `permissions` kulcsa)

| Jogosultság | Tulajdonos | Vezető | Pénztáros | Könyvelő | Mit enged |
|---|---|---|---|---|---|
| `import.view` | ✓ | ✓ | – | – | a futások listája, állapot, számlálók, a sablonok listája |
| `import.run` | ✓ | ✓ | – | – | feltöltés, hozzárendelés, előnézet, próbaimport, indítás, megszakítás, hibajelentés letöltése, forrásfájl törlése, sablon mentése és törlése; a célpont `requiredPermission()` jogosultságával együtt |
| `import.undo` | ✓ | ✓ | – | – | lezárt futás visszavonása a határidőn belül; a célpont `requiredPermission()` jogosultságával együtt |

A Könyvelő szerepkör csak `*.view` és `*.export` jogosultságot kaphat (`docs/permissions.md`), az `import.view` pedig nem adatmegtekintés, hanem a futások kezelőfelülete, ezért a javasolt alapkiosztás szerint nincs neki. A mátrix a `docs/permissions.md` új `## import` szakaszába kerül (a `PermissionMatrixTest` forrása), az I1 PR-ben; a hivatkozott szerep-kombinációk (pl. `import.run` megvan, `customers.manage` nincs → 403) külön tesztet kapnak. A kiosztás az `ft-permissions` skill szerint.

### 9.2 Csomag (Entitlements)

- A terv 5. pontja szerint az **import minden csomagban elérhető** (Start, Üzlet, Prémium, Barát), a vásárlói törzs szintén. Ez az Import modul csomagjára vonatkozik; **a célpont akkor látszik, ha a célmodul is engedélyezett a bérlőnek**: ügyfél és termék minden csomagban, a **beszállító-import csak az Üzlet csomagtól** (a Purchasing, „Beszerzés, beszállítók” sor a tervben). A kapcsolat a bérlői modul-engedélyezésen (`Entitlements::hasModule`) át egyetlen helyen dől el, a felhasználónak a hiányzó csomag miatt rejtett célpont helyett megjelenhet egy tájékoztató („Ez a funkció az Üzlet csomagtól érhető el”).
- A csomagonkénti modullista a Core Entitlementsben él (`core_plans.default_modules`, a `PlanSeeder` tölti); az `import` felvétele az Architekt/Core feladata (I0). Az Import `module.json` `plans` mezőjének értelmét az Architekt egyezteti (a Catalog és a Purchasing is `"plans": []`-t használ).
- **Korlátok:** a termékimport előnézete a `products` korláthoz méri az új termékek számát (`withinLimit`), és a túllépést sorhibával (`limit_exceeded`) jelzi; a fájlok átmeneti tárhelye nem számít bele a `storage_mb` korlátba (D8 mellékpont).

### 9.3 Feature flagek (terv 26. pont, DoD F7)

Az Import `module.json` `features` kulcsában, alapból kikapcsolva, `ft:flag:enable <flag> --reason="…"` paranccsal kapcsolható:

| Flag | Mit kapcsol |
|---|---|
| `import.customers` | az ügyfél-célpont és az Import útvonalak (flag nélkül 404, a hitelesítés előtt, a Core `feature:` middleware-ével) |
| `import.suppliers` | a beszállító-célpont |
| `import.products` | a termék-célpont és a profilok |
| `import.undo` | a visszavonás |

A flag törlése a teljes bevezetés után legkésőbb két kiadáson belül (a `ft-feature-flags` szerint); a bekapcsolásról Zsolt dönt, a pilot-telepítés lépéseként.

## 10. Felület

Inertia + Vue oldalak a modul `resources/js/pages/import/` alatt (a Catalog és a Customers mintájára); útvonalak `/app/import` alatt (`auth`, `verified`, `tenant`, `feature:` middleware). A javasolt útvonalak (tervezet; a Wayfinder-függvények a megvalósításkor generálódnak):

| Útvonal | Oldal / művelet |
|---|---|
| `GET /app/import` | **Áttekintés:** célpont-kártyák (ügyfelek, beszállítók, termékek: csak a bérlőnek elérhetők), „Új import”, a korábbi futások listája (állapot, számlálók, dátum, ki indította) |
| `POST /app/import/runs` | feltöltés (célpont + fájl), átirányítás a futás oldalára |
| `GET /app/import/runs/{run}` | a **futás oldala**: az állapot szerinti lépés (hozzárendelés → előnézet → próbaimport → indítás → előrehaladás → eredmény); futás közben lekérdezéses frissítés (Inertia polling, 2 mp) |
| `PUT /app/import/runs/{run}/mapping` | hozzárendelés és opciók mentése |
| `POST /app/import/runs/{run}/validate`, `/dry-run`, `/start`, `/cancel`, `/resume`, `/revert` | a lépések indítása |
| `GET /app/import/runs/{run}/errors.csv` | hibajelentés (streamelt, privát, `attachment`) |
| `DELETE /app/import/runs/{run}/file` | a forrásfájl azonnali törlése |
| `GET /app/import/{target}/sample.csv` | fejléces minta-CSV a célponthoz (a célpont `fields()` listájából) |
| `GET/POST/DELETE /app/import/templates` | mentett hozzárendelések |

Felületi szabályok:

- A **hozzárendelés** lépésen fejléc-soronként egy legördülő: a célpont mezői (kötelezőnek jelölve, kulcsmezők jelölve), „kihagyás”; az előnézet-táblázat az első 20 sort mutatja; a felismert kódolás, elválasztó és lap felülbírálható; futásszintű opciók magyarázó szöveggel.
- Az **előnézet** összesítő kártyákat ad (új, frissül, változatlan, kihagyva, hibás, figyelmeztetés), szűrhető sorhiba-listát (mezőnév, kód, üzenet; értékkel nem), és a „Hibajelentés letöltése” gombot. A hibás sorok száma és az `error_policy` hatása az indítás gombnál felirat.
- **Üres és hibaállapotok** (mind lefordítva, hu és en): nincs még futás („Itt jelennek meg az importjaid”, a minta-CSV letöltésének linkjével); nincs elérhető célpont (flag vagy csomag miatt: tájékoztató, nem üres oldal); a fájl nem olvasható (kódolás, formátum, titkosított, túl nagy, üres, túl sok sor); nincs fejlécsor; minden sor hibás; a fájl lejárt/törölt („Töltsd fel újra”); futás megszakítva vagy sikertelen („Folytatás”, „Új futás”); a visszavonás már nem elérhető (ablak lejárt); jogosultság hiánya (403 oldal a Core szerint); hálózati hiba a pollingnál.
- **Elérhetőség:** a táblák billentyűzettel kezelhetők, az állapot nem csak színnel jelzett, a folyamatjelző `aria-live` (DoD felületi ellenőrzés a PR-ben).
- **Fordítás** (`ft-i18n`): modulonként `modules/Import/lang/{en,hu}/import.php` (felület, állapotok), `issues.php` (általános hibakódok: `required_missing`, `invalid_value`, `value_too_long`, `duplicate_key_in_file`, `missing_key`, `ambiguous_match`, `key_conflict`, `limit_exceeded`, `formula_like_value`, `numeric_cell_in_text_field`, fájlszintű kódok). A **célpont-specifikus** mezőfeliratok, fejléc-változatok és hibakódok a célmodul saját fordításában vannak (`customers::import.fields.name`, `customers::import.issues.invalid_type`, …), mert a mezőket és szabályokat a célmodul birtokolja. A hibajelentés nyelve a futás létrehozásakor mentett `locale`. A pénz és a dátum a Core `IntlFormatter`-ével, a bérlői időzónában (`TenantTimezone`) jelenik meg. Hiányzó kulcs nincs (`ft:i18n:check`, CI `lint`).
- **Súgóoldal** hu és en nyelven (DoD F5), az I1-ben a „Nyitott feladat” tartozás is lehet, ha a Core súgója még nincs; a minta-CSV letöltés és a mezők táblázata a súgó része.
- **Navigáció:** `navigation.json` bejegyzés az Import modulnak, a flag mögött.

## 11. Teszt- és elfogadási terv

### 11.1 Tesztréteg

| Réteg | Mit | Hol |
|---|---|---|
| Egységteszt | `EncodingDetector` (UTF-8, UTF-8 BOM, UTF-16, Windows-1250, ISO-8859-2 minták; érvénytelen bájtok), `ValueParser` (tizedesvessző, ezres elválasztó, `Ft`, dátumformák, üres/szöveges érték), CSV-olvasó (elválasztók, idézőjel, sortörés cellában, üres sorok, fejléc nélküli fájl), kulcs-normalizálás | `modules/Import/tests` |
| **Szerződéses alapteszt** | a Core-ban egy absztrakt tesztosztály (`ImportTargetContractTestCase`), amelyet minden célmodul kiterjeszt: idempotencia (kétszer ugyanaz → második `Unchanged`, nincs esemény/audit), `DryRun` nem hagy sort/eseményt/auditot, validációs azonosság a HTTP-felülettel, `plan()` és `apply()` összhang, kétértelmű találat, bérlő-elkülönítés, nincs cellaérték a hibában és az audit kontextusban, `revert()` köre | Core tesztsegéd + a célmodulok tesztjei |
| HTTP-teszt | feltöltés, hozzárendelés, előnézet, indítás, hibajelentés letöltése, törlés; jogosultsági mátrix (`import.*` és a célpont jogosultsága, minden cella); flag kikapcsolva 404; csomag nélküli célpont 403/rejtett | modul |
| Sorfeladat-teszt | szakaszos feldolgozás, újraindítás közbeni folytatás, megszakítás, elakadás-jelzés, `failed` állapot, `TenantAware` (a bérlő a payloadból), két bérlő párhuzamos futása | modul |
| Bérlő-elkülönítési teszt | A nem látja, nem tölti le, nem indítja, nem vonja vissza B futását és sablonját (404); B fájlja A útvonalán nem érhető el; a célpont csak A rekordjait írja | modul (DoD P3) |
| Biztonsági tesztek | méret- és sorkorlát, kiterjesztés–tartalom eltérés, makrós és titkosított fájl, útvonalbejárás az eredeti névben, képlet-kezdő értékek be- és kimenetnél, zip-bomba (a tesztben generált, apró tömörített fájl), XXE és „billion laughs” XLSX, `Http::preventStrayRequests()` (az olvasó nem kezdeményez hálózati kérést), sebességkorlát 429 | modul |
| Architektúra | a meglévő phpat szabályok zöldek; az új forrás-higiéniai teszt (más modul táblaelőtagja nincs az Import forrásában) | `tests/Architecture`, modul |
| Fordítás | `ft:i18n:check`: hiányzó kulcs nincs `en`/`hu` nyelven, az Import és a célpontok névterében is | CI `lint` |
| Mintafájl-tesztek (I4, I6) | a profilonkénti anonimizált mintafájl a várt mezőket és számokat adja (jellemző teszt az 1.x JutaSoft viselkedéssel; terv 20. pont) | modul, a modul tesztjeinek fixture-mappája |
| Teljesítmény | 100 000 soros ügyfélfájl: memóriahasználat (streamelés), időtartam, a futás alatt a kassza-útvonalak válaszideje (DoD R3, `docs/load-test.md`) | az I1 után |
| Böngészős folyamat | feltöltés → hozzárendelés → előnézet → próbaimport → indítás → eredmény → hibajelentés → (I5) visszavonás, hu és en felületen (DoD F2; a Playwright a CI-ben még nincs, addig T3 preview, a lépésekkel a naplóban) | kézi |

### 11.2 Az I1 szelet elfogadási feltételei (DoD 4. pont formája)

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A bérlő, `import.customers` bekapcsolva, Vezető | feltölt egy érvényes UTF-8 CSV-t 100 ügyféllel | a futás `uploaded` állapotú, a fájl a bérlő privát útvonalán van, az `import.run.created` audit sor megvan, személyes adat nélkül | Teszt (HTTP) |
| 2 | `import.customers` kikapcsolva | bármely Import útvonalat kéri | 404 | Teszt |
| 3 | Pénztáros vagy Könyvelő | az Import útvonalait kéri | 403 (`import.view`/`import.run` nélkül), nem keletkezik futás | Teszt (mátrix) |
| 4 | Vezető `import.run`-nal, de `customers.manage` nélküli egyedi szerepkörrel | importot indítana | 403, nem keletkezik ügyfél | Teszt |
| 5 | Windows-1250 kódolású CSV ékezetes nevekkel | a hozzárendelés lépés megnyílik | a felismert kódolás „Windows-1250”, az előnézetben az ékezetek helyesek; a kódolás átállítása újraolvas | Teszt |
| 6 | UTF-8 BOM-os, `;` elválasztós CSV, tizedes- és ezres elválasztóval | előnézetet kér | az oszlopok szétválnak, a mezők típusos értéke helyes | Teszt |
| 7 | 10 sor: 6 új, 2 meglévő módosítással, 1 változatlan, 1 érvénytelen e-mail | előnézetet kér | az összesítő 6 új, 2 frissül, 1 változatlan, 1 hibás; a hibás sorban `invalid_value` a `email` mezőn, **cellaérték nélkül** | Teszt |
| 8 | ugyanez | próbaimportot futtat | az adatbázisban az ügyfelek száma, az `updated_at` értékek és az audit sorok változatlanok, esemény nem ment ki | Teszt (`Event::fake()`) |
| 9 | ugyanez, indítás | a sorfeladat lefut | 6 létrejött, 2 frissített, 1 változatlan, 1 hibás (a hibás sorból nem keletkezik rekord); minden létrehozott/módosított sorra `CustomerCreated`/`Updated` esemény és `customers.customer.*` audit az `importRunId`-vel és a futást indító aktorral | Teszt |
| 10 | a 9. pont utáni állapot | **ugyanazt a fájlt** újra feltölti és lefuttatja | 0 létrejött, 0 frissített, 9 változatlan, és a hibás sor **ugyanúgy hibás marad** ugyanazzal a hibakóddal (nem keletkezik belőle rekord, és nem számít sikeresnek vagy változatlannak); nem keletkezik új ügyfél, esemény vagy audit sor; a felület jelezte, hogy a fájlt korábban importálta | Teszt |
| 11 | két sor ugyanazzal az adószámmal a fájlban | előnézet | az első sor érvényes, a második `duplicate_key_in_file` | Teszt |
| 12 | a bérlőben két ügyfél ugyanazzal az e-mail címmel | a fájl sora ezt az e-mailt hordozza adószám nélkül | `ambiguous_match`, a sor kimarad, egyik ügyfél sem módosul | Teszt |
| 13 | sor adószám és e-mail nélkül, alapbeállítás | előnézet | `missing_key` hiba | Teszt |
| 14 | `error_policy = require_clean`, egy hibás sor | indítani próbál | az indítás elutasítva, nem keletkezik ügyfél | Teszt |
| 15 | az előnézet után a hozzárendelést módosítja | indítani próbál újraellenőrzés nélkül | elutasítva, új előnézet kell | Teszt |
| 16 | futó import | `cancel` | a szakaszhatáron `cancelled`, a már alkalmazott sorok megmaradnak, a számlálók egyeznek a főkönyvvel | Teszt |
| 17 | a sorfeladat a 3. szakasz közepén leáll és újraindul | a feladat folytatódik | a lezárt sorokat átugorja, nincs duplikált ügyfél, a végszámlálók egyeznek a hibátlan futáséval | Teszt |
| 18 | A és B bérlő, B futása | A felhasználója az `…/runs/{B futása}`, `errors.csv`, `start`, `file` útvonalakat kéri | 404, B futása és fájlja változatlan | Teszt (`ImportTenantIsolationTest`) |
| 19 | A bérlő sorfeladata fut, B-nek is van ügyfele ugyanazzal az e-mail címmel | a feladat lefut | csak A ügyfelei változnak | Teszt |
| 20 | `=HYPERLINK(…)` kezdetű név a bemenetben | hibajelentést tölt le (sorhibánál) és importál | a név eredetiben mentődik, `formula_like_value` figyelmeztetés van, a jelentés celláiban `'` előtag | Teszt |
| 21 | 21 MB-os fájl, 100 001 soros fájl, `.xlsx` néven CSV-tartalom | feltölt | elutasítva (`file_too_large`, `too_many_rows`, `format_mismatch`), nincs futás vagy `validation_failed` | Teszt |
| 22 | a futás befejezése utáni 8. nap | az ütemezett takarítás lefut | a forrásfájl törölt, a futás `file expired`, a számlálók és a főkönyv megvan, a hibajelentés már csak kódokat és sorszámokat ad | Teszt |
| 23 | Vezető | törli a forrásfájlt kézzel | a fájl azonnal törlődik, `import.file.deleted` audit készül | Teszt |
| 24 | a futás és a hibák | a naplót (alkalmazásnapló, audit, főkönyv, feladat-payload) átnézzük | nincs benne e-mail, telefon, cím vagy adószám nyers értéke | Teszt (a `LogRedactionTest` mintájára, az `App\Logging\SensitiveDataRedactor` mellett) |
| 25 | hu és en felület | az oldalak megnyílnak | minden szöveg a saját nyelvén, hiányzó kulcs nélkül | CI (`ft:i18n:check`), Review |
| 26 | Vezető a böngészőben | végigmegy a teljes folyamaton a mintafájllal | minden lépés sikeres, az üres és hibaállapotok megjelennek | Kézi (T3 preview, lépésekkel a naplóban) |
| 27 | 100 000 soros ügyfélfájl | az import lefut | a memóriahasználat nem nő a sorszámmal, a futás befejeződik; az idő és a memória a naplóban | Kézi / terheléses teszt (DoD R3) |
| 28 | meglévő ügyfél `12345678-1-23` adószámmal, a fájl sora `12345678123` (vagy kisbetűs/szóközös változat) | indítja az importot | ugyanaz az ügyfél frissül (nem keletkezik új), és a kézi felületen mentett adószám is ugyanazt a kulcs-értéket adja | Teszt |
| 29 | 100 000 ügyfelű bérlő | a kulcs-keresés lefut | a lekérdezés a `(tenant_id, tax_number_key)` indexet használja, táblaszken nincs (`EXPLAIN` a naplóban) | Kézi / terheléses teszt (DoD R3) |

A további szeletek feltételei az ő PR-jükkel készülnek ugyanebben a formában; a vázuk:

- **I2:** XLSX/XLS olvasás (lap- és fejlécválasztás, dátum- és számcella, szöveg típusú mező számcellával), zip-bomba, XXE, titkosított/makrós/hibás fájl elutasítása, sablon mentése–betöltése–törlése és bérlő-elkülönítése.
- **I3:** a beszállító-célpont az I1 összes releváns feltételével; Start csomagú bérlőnél a célpont nem látszik; a kulcs adószám, majd név.
- **I4:** kategória név szerint (ismeretlen: hiba, opcióval létrehozás), `limit_exceeded`, a cikkszám egyedisége bérlőn belül, Axel Pro és JutaSoft mintafájl-teszt, profilfelismerés; a JutaSoft a regressziós mintával az 1.x viselkedést adja.
- **I5:** visszavonás ablakon belül/után, módosított rekord kimarad, hivatkozott rekord kimarad, a pillanatképek törlése az ablak végén, jogosultság és audit.
- **I6:** minden új termékmező hozzárendelése, kerekítés és pénz (Money, nincs lebegőpontos érték), készlet-különbözet (idempotens), a negatív készlet tiltása, profilonként a mintafájl-teszt.

### 11.3 Szeletenkénti definition of done

Minden szelet: a [`definition-of-done.md`](definition-of-done.md) 1. pontja (P1–P15) és 2. pontja (F1–F10) teljesül, az alábbi kiegészítésekkel:

- **F1** a szelet elfogadási feltételei a fenti formában az első PR leírásában és a modul `details.md`-jében, bizonyítékkal.
- **F3** az `import.*` jogosultságok mátrixa a `docs/permissions.md`-ben, minden cellára teszttel; a célpont jogosultságával kombinálva is.
- **F4** minden állapotváltoztató művelet auditált (8.7 pont), a `docs/audit.md` bővítve.
- **F7** a szelet flag mögött, alapból kikapcsolva.
- **F8** az `ImportTarget` szerződéses tesztje minden célmodulban; a kiadott események tesztelve; a modul verziója a `module.json`-ban és a `composer.json`-ban egyezik.
- **F9** külső rendszer nincs (a termékkép-letöltés és az API-forrás későbbi szelet); a tesztben `Http::preventStrayRequests()`.
- **P15** a Core `Contracts\Import` az **I0** PR-ben (Architekt) vagy a DoD kivétele szerint a funkció PR-jében, „Szerződésváltozás” szakasszal; a célmodulok módosítása a saját águkon.
- Új függőség (I2) külön jóváhagyással; **R3** teljesítményt érintő rész (nagy tábla, új index a `customers_customers`-on) után a terheléses teszt újra fut.

## 12. Becslés és függőségek

**Nagyságrend** (ügynöki munkamenet = egy, egy ágra kiterjedő munkamenet a QA-javításokkal együtt; nem vállalás, a mintafájlok és a döntések függvénye):

| Szelet | Becslés | Megjegyzés |
|---|---|---|
| I0 | 1–2 munkamenet | szerződés, tesztalap, limiterek, csomag-modullista |
| I1 | 8–10 munkamenet (motor ~5–6, Customers célpont ~2–3, felület és súgó ~2) | a legnagyobb szelet; érdemes két ágra bontani: a motor egy tesztcélponttal (a Customers-célpont nélkül), majd a Customers célpontja |
| I2 | 3–4 munkamenet | könyvtár-jóváhagyás és biztonsági tesztek miatt |
| I3 | 2 munkamenet | az I1 mintájára |
| I4 | 4–5 munkamenet | profil-motor és két profil; a JutaSoft mintafájl kell |
| I5 | 3 munkamenet | célmodulonként `revert()` |
| I6 | termékmezőnként és profilonként 1–2 munkamenet | a Catalog/Inventory szeleteitől és a mintafájloktól függ |
| I7 | külön felmérés | az API-k ellenőrzése után |

A terv 16. pontja szerint az Import a 3. szakaszba tartozik (Catalog, Inventory, Import), a profilok közül az Axel Pro és a JutaSoft ott, a többi a mintafájlok beérkezése szerint, legkésőbb a pilot (10. szakasz) előtt.

**Mi kell előbb (sorrendben):**

1. Az Architekt döntése a 6. pont megoldásáról (D2–D5) és az I0 szerződés.
2. A Customers `CustomerWriter` kivonása, a normalizált kulcs-oszlop és az index (D20; a Customers ügynök, az I1 célpont része, **a döntésnek az I1 indulása előtt meg kell lennie**; az Import motorja tesztcélponttal addig is fejleszthető).
3. Zsolt döntései a korlátokról, megőrzési időkről, a kulcs nélküli sorokról (D8–D11), és az első szelet jóváhagyása (D1).
4. Az XLSX/XLS könyvtár jóváhagyása és ellenőrzése (D7) az I2 előtt.
5. Az objektumtár (privát `s3`) rendelkezésre állása a feltöltéshez; helyben és tesztben RustFS megvan; élesben a szolgáltató kiválasztása és a szerveroldali titkosítás (D17).
6. A sorfeladat-sor: élesben a `compose.prod.yaml` workere a `critical,default` sorokat dolgozza fel; külön `imports` sor új worker-paramétert igényelne (D6); addig a `default` sor, szakaszos feldolgozással.
7. Zsolt: a forrásprogramok valódi, anonimizált mintafájljai (I4, I6); a jogi szöveg az import felületére (8.6 pont).
8. Catalog: `ProductWriter`, `products` korlát, vonalkód/ár/ÁFA/márka/mértékegység szeletek (I4, I6); Inventory: induló készlet (I6).
9. Admin (2.3): a profilfeltöltés rendszergazdai felülete (D18), a feature flag kapcsolása.

## 13. Nyitott döntések

Javasolt alapérték mindegyiknél; **ha nincs ellenvetés, ezekkel indul a fejlesztés.**

| # | Döntés | Kié | Javasolt alapérték |
|---|---|---|---|
| D1 | Az első szelet | Zsolt | ügyfélimport CSV-ből (3.4 pont indoklása); a termék az I4-ben |
| D2 | A célpont-szerződés alakja | Architekt | közös `ImportTarget` a Core `Contracts\Import` alatt, célmodul valósítja meg, tag-regisztrációval; alternatíva: modulonkénti írási szerződések és Import-oldali adapterek |
| D3 | A közös értékobjektumok helye | Architekt | Core `Contracts\Import` |
| D4 | Soronkénti audit az importnál | Architekt | igen, a célmodul meglévő auditja a futás azonosítójával, plusz futásszintű `import.run.*` audit; ha a mennyiség gondot okoz (100 000 sor = 100 000 audit sor), a mérés (R3) után futásszintű összevonás |
| D5 | A célmodulok eseményei kapjanak-e `importRunId`-t | Architekt | igen, opcionális, záró paraméterként, visszafelé kompatibilisen |
| D6 | Sor az importnak | Architekt, DevOps | I1: `default` sor szakaszos feldolgozással; külön `imports` sor és worker, ha a terheléses teszt indokolja |
| D7 | XLSX/XLS olvasó könyvtár (döntve az I2-ben: `phpoffice/phpspreadsheet` 5.12.0, lásd `docs/modules/Import/details.md`) | Architekt, Zsolt | CSV saját olvasóval; XLSX streamelő könyvtárral; XLS csak olvasó módban, korlátozva, vagy „mentsd XLSX-ként” útmutatással, a könyvtár PHP 8.5-ös, licenc-, XXE- és memória-ellenőrzése után |
| D8 | Korlátok | Zsolt | 20 MB, 100 000 sor, 200 oszlop; az átmeneti fájl nem számít a `storage_mb` korlátba |
| D9 | Megőrzési idők | Zsolt | nem indított feltöltés 24 óra; forrásfájl a befejezés után 7 nap; visszavonási ablak 14 nap; főkönyv 90 nap (`import.upload_retention_hours`, `import.file_retention_days`, `import.undo_window_days`, `import.ledger_retention_days` konfiguráció) |
| D10 | Kulcs nélküli ügyfélsor | Zsolt | hiba (`missing_key`); opcióra név + irányítószám + város + cím összetett kulcs, figyelmeztetéssel |
| D11 | Kulcs-duplikáció a fájlon belül | Zsolt | az első sor érvényes, a többi hiba (`duplicate_key_in_file`); alternatíva: az utolsó nyer |
| D12 | A visszavonás köre | Architekt, Zsolt | I5: ügyfél, beszállító, termék és az induló készlet. **Eltérés (2026-12-07):** a termék a soft delete hiánya miatt végleges törléssel, csak hivatkozás nélküli rekordra vonható vissza; soft delete bevezetésekor felülvizsgálandó. Az induló készlet ellentétes mozgással |
| D13 | Induló készlet | Zsolt, Architekt | külön `stock` célpont az Inventoryban, két egymás utáni futás ugyanabból a fájlból; a kívánt mennyiség és a meglévő különbözete `Adjustment`; új `Opening` ok csak ha a riportok külön kérik |
| D14 | Csomag | Zsolt | Import minden csomagban; a beszállító-import az Üzlet csomagtól (a Purchasing szabálya szerint) |
| D15 | Flagek | Zsolt | célpontonként (`import.customers`, `.suppliers`, `.products`, `.undo`), alapból ki; a bekapcsolás a pilot-telepítés lépése |
| D16 | CSV-cella semlegesítő | Architekt | közös Core segéd, a Reports CSV-exportja is használja (külön PR a Reportsban) |
| D17 | A forrásfájl titkosítása | Zsolt | szolgáltatói objektumtár-titkosítás (a szolgáltató kiválasztásakor igazolandó); alkalmazásszintű titkosítás nem az első szeletekben |
| D18 | Profilok kezelése | Zsolt | profilok a tárban (`modules/Import/profiles/*.json`), a rendszergazdai feltöltés az Admin (2.3) után külön szeletben |
| D19 | Pont és összes költés az ügyfél-importban | Zsolt | az oszlopok figyelmeztetéssel kimaradnak, amíg a Loyalty/POS meg nincs; a számlálóban látszik |
| D20 | Kulcs-normalizálás tárolása (**az I1 indulása előtti feltétel**) | Architekt, Customers és Beszerzés ügynök | a `CustomerWriter` és a `SupplierWriter` a normalizált adószámot külön, indexelt `tax_number_key` oszlopba írja (a megjelenített érték változatlan; backfill sorfeladattal); a név- és e-mail-egyezés index-jelölteken és célpont-oldali végső összehasonlításon alapul; a Catalog `sku` ma is sargable, a vonalkód normalizáltan tárolva jön. Alternatíva: a normalizált érték írása a `tax_number` oszlopba (megváltoztatná a megjelenített adószámot és az Invoicing pillanatképét) |
| D21 | Az ügyfél- és beszállítókulcs sorrendje | Zsolt | ügyfél: adószám, majd e-mail; beszállító: adószám, majd név. Indok: a terv 19. pontja a kulcsokat sorrend nélkül sorolja („e-mail vagy adószám”, „adószám vagy név”); az adószám (különösen a cégnél) megbízhatóbban azonosít, az e-mail a Customers táblában nem egyedi, és gyakran közös (pénzügyi kapcsolattartó), így e-mail-első sorrendnél több lenne a `ambiguous_match`. Alternatíva: e-mail első |

**Feltevések, amelyeket Zsolt megerősítése kér** (DoD 4. pont): az ügyfél alapértelmezett típusa (6.2, Customers sor); a termék alapértelmezett típusa `finished_good`; az Import jogosultsága a Könyvelőnek nincs; a hibajelentés magyar Excelhez `;` elválasztóval és UTF-8 BOM-mal készül.

## 14. Ami nincs kipróbálva

Ez tervdokumentum: kód, migráció, teszt nem készült, parancs a megvalósítás ellenőrzésére nem futott le. A dokumentum a repó mai állapotából (a modulok `details.md` fájljai, a `Http\Requests` és `Services` könyvtárak listája, a `ModuleBoundaries.php`, a `RateLimitServiceProvider`, a `compose` fájlok sorkezelő parancsai) és a tervből készült; a következők **nem ellenőrzöttek**, a megvalósítás előtt igazolandók:

- az XLSX/XLS könyvtárak PHP 8.5-kompatibilitása, licence, XXE- és memóriaviselkedése;
- a Windows-1250 és az ISO-8859-2 megkülönböztetésének megbízhatósága valódi magyar exportfájlokon;
- hogy az egyes forrásprogramok melyik formátumot, kódolást és oszlopneveket adják (a mintafájlok még nincsenek meg);
- a `plans: []` mező és a `core_plans.default_modules` kapcsolata a modulok csomagonkénti elérhetőségével;
- az 1.x `ImportProfiles.php`, `SpreadsheetNumber` és `ProductRowNormalizer` tényleges viselkedése (az 1.x tár ebben a munkában nem volt elérhető; a terv hivatkozik rájuk specifikációként);
- a becslések; a terheléses teszt (100 000 sor) eredménye.
