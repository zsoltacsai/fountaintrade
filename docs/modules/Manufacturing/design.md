# Manufacturing (gyártás és összeszerelés) modul – terv

Állapot: **tervezet, 2026-12-10. Kód nem készült**, a `modules/Manufacturing/` mappa nem létezik. A megvalósítás a 20. pont szeletei (M0…M12) szerint jön, külön PR-okban és ágakon. A `Contracts`, a közös események, a Core, a `module.json` formátuma és más modulok szerződéseinek változtatása az Architekt hatáskörébe tartozik; a 13. pont gyűjti a szerződés-igényeket.

Az igény: a terv ([`fountaintrade-plan.md`](../../fountaintrade-plan.md)) 24. pontja (Gyártás és összeszerelés, 2026-11-27), a 16. pont „8a. Manufacturing” sora és a 2. pont funkcióleltárának „Gyártás, összeszerelés, BOM” sora, egyetlen, szeletekre bontott tervbe foglalva.

Jelölések: **ellenőrzött** = a tár adott fájljában utánanéztem; **ellenőrizendő** = nem volt ellenőrizhető vagy nem lett ellenőrizve, a megvalósítás előtt igazolni kell (a 19. pont gyűjti); **szerződés-igény** = az Architekt hatáskörébe tartozó változtatás; **javaslat** = felülírható alapértelmezés, a döntés a Tulajdonosé (a 18. pont gyűjti, T1…T17). A terv 24. pontjának 2026-11-27-i döntéseit ez a dokumentum **adottnak veszi, nem írja felül**; ahol egy döntés a megvalósításhoz pontosítást kér, az a 18. pontban kérdésként szerepel.

## 1. Összefoglaló

- A modul a bérlő saját gyártását és összeszerelését követi: **anyagjegyzék (receptúra)** verziókkal, **gyártási rendelés** állapotgéppel, **készrejelentés**, amely egy tranzakcióban csökkenti az alapanyagok és növeli a késztermék készletét az Inventory `StockLedger` szerződésén át, **önköltség** (anyag, munka, rezsi), **hiánylista** és beszerzési javaslat, riportok.
- Két munkamód (a terv döntése): **egyszerű összeszerelés** (egy lépés: mennyit, miből) és **valódi gyártás** (rendelés, részleges készrejelentés, tételszám, selejt, később műveletek és minőségellenőrzés). Az adatmodell közös, a mód csak a felület részletességét adja.
- A készletet a modul **nem tárolja**: minden mennyiség az Inventoryban él, a Manufacturing a saját bizonylatait (rendelés, készrejelentés) és a mozgások azonosítóit őrzi.
- **A legnagyobb hiányzó előfeltétel a készletértékelés:** a tárban ma nincs készletérték (az Inventory csak mennyiséget tárol, ellenőrzött). Az önköltség anyagrésze ezért az első szeletben a Catalog beszerzési árából számolható, a mérlegelt átlagár vagy a FIFO az Inventory értékelési szeletére vár (T2, 9. pont).
- Az 1.x-ben nincs gyártási modul (a terv 2. pontja), ezért `import-v1` adat nincs; az anyagjegyzék táblázatból importálható lesz (M11).
- A becsült ráfordítás a teljes tervre kb. 34–39 munkanap, 13 szeletben; az első használható állapot (anyagjegyzék, rendelés, készrejelentés) az M0–M4 után, kb. 12,5–14,5 munkanap.

## 2. Üzleti terület, célfelhasználók, határok

### 2.1 Kinek készül

Kisvállalkozás, amely a kassza és a webshop mellett maga is előállít vagy összeállít árut. A pilot „barát” bérlők (az `owner-decisions.md` D10 döntése) közül azoknak, akik ilyet csinálnak. Tipikus esetek:

| Eset | Példa | Mód |
|---|---|---|
| Csomag, készlet-összeállítás | ajándékkosár, szett, előre csomagolt egység | egyszerű összeszerelés |
| Kézműves és kisüzemi gyártás | szappan, gyertya, kozmetikum, ékszer, bútor-alkatrész | valódi gyártás, tételszámmal |
| Élelmiszer-előállítás | pékáru, lekvár, pörkölt kávé, szendvics | valódi gyártás, tételszám és szavatossági idő, kihozatal |
| Kiszerelés, átcsomagolás | ömlesztett áru kisebb kiszerelésbe (1 zsák → 40 zacskó) | egyszerű összeszerelés, veszteséggel |
| Bontás | egy termék több termékre (fél sertés → részek) | melléktermékes anyagjegyzék (M5) |

A szereplők: **Tulajdonos** és **Vezető** (receptúra, rendelés, költség), **gyártó munkatárs** (készrejelentés; ma nincs ilyen beépített szerepkör, lásd T9), **Könyvelő** (csak olvas: bizonylatok, önköltség).

### 2.2 Nem-célok (ez a terv nem tartalmazza)

- Kapacitástervezés, gép- és műszakbeosztás (a terv szerint a műszakbeosztás 2.1 utáni), véges kapacitású ütemezés, Gantt.
- Teljes MRP (időfázisos nettósítás, automatikus rendelésfeladás): a hiánylista és a javaslat emberi döntést készít elő.
- Bérmunka (kihelyezett gyártás, beszállítónál lévő anyag), vevői rendelésre gyártás összekötése a rendeléssel (a Channels rendelés-tára után dönthető el).
- Sorozatszám (egyedi darabkövetés): az Inventoryban halasztva van (ellenőrzött: Inventory `details.md`, lefedettségi tábla), a Manufacturing addig csak tételszámot (LOT) kezel.
- Mértékegység-átváltás (T11), gyártási bérszámfejtés, munkaidő-nyilvántartás, jövedéki és élelmiszer-biztonsági (HACCP) nyilvántartás. A tételkövetési riport (15. pont) ezekhez adatot ad, de a jogszabályi megfelelést nem állítja.

### 2.3 Szóhasználat (hu / en, a kód és a fordítási kulcsok alapja)

| Magyar | Angol (kód) | Jelentés |
|---|---|---|
| anyagjegyzék, receptúra | BOM (`Bom`) | egy termék előállításához szükséges komponensek és mennyiségek; a felületen egyszerű módban „összetevők”, valódi gyártás módban „receptúra” |
| komponens | component | az anyagjegyzék egy sora (alapanyag, félkész vagy készáru) |
| helyettesítő | substitute | egy sor komponense helyett felhasználható másik termék |
| gyártási rendelés | production order (`ProductionOrder`) | mit, mennyit, mikorra, melyik telephelyen (a terv „gyártási megrendelés” szava ugyanez) |
| készrejelentés | completion (`Completion`) | egy rögzített gyártási esemény: felhasznált anyag, elkészült és selejt mennyiség |
| kihozatal | yield | az anyagjegyzék egy tételéből (batch) kijövő mennyiség |
| veszteség | loss | a komponens tervezett többletfogyása (százalék a soron) |
| selejt | scrap | elkészült, de készletre nem vehető késztermék |
| melléktermék | by-product | a gyártás másik, készletre vett kimenete |
| hiánylista | shortage list | a nyitott rendelésekhez hiányzó komponensek |
| visszavonás | reversal | lezárt készrejelentés ellentételezése új mozgással |

## 3. Kiindulás: mi van a tárban (ellenőrzött tények)

- **Catalog** ([`details.md`](../Catalog/details.md)): terméktípus `Contracts\ProductType` (`RawMaterial`, `SemiFinished`, `FinishedGood`); a termék egyetlen, szabad szöveges `unit` mértékegységgel (átváltás nincs); `purchasePriceNet` (`?Money`, a bérlő pénznemének legkisebb egységében, egész szám); `ProductCatalog::findMany`, `findBySku`, `search`; archivált termék (`ProductData::archived`); események: `ProductCreated`, `ProductUpdated`, `ProductArchived`, `ProductRestored`, `ProductDeleted`, `ProductPriceChanged`.
- **Inventory** ([`details.md`](../Inventory/details.md)): `StockLedger::record(StockMovementInput)` egy mozgást ír (telephely × termék), a mennyiség `decimal(12,3)`, szövegként; okok: `Receipt`, `Issue`, `Adjustment` (és az átvezetés belső okai); **a készlet nem mehet negatívba** (`InsufficientStock`), az `allowNegative` kizárólag a POS offline szinkroné; tétel (LOT) és szavatossági idő: `StockMovementInput::$lots`, FEFO kiadás, a kiadás (`Issue`) lejárt tételből soha nem vesz; `StockLots::forProduct`, `expiring`; `StockChanged` esemény commit után; archivált termékre csak csökkentő mozgás megy; **nincs készletérték, nincs lekötött (foglalt) mennyiség, nincs sorozatszám**; a mozgásnak nincs általános forráshivatkozása (csak `note` és `importRunId`).
- **Purchasing** ([`details.md`](../Purchasing/details.md)): beszállítói törzs, áruátvétel (tételenként `unit_cost_net`, készletmozgással), beszerzési rendelés piszkozat–megrendelés–lemondás a `purchasing.orders` flag mögött; a **bevételezés rendeléshez kötése (PR2) nincs kész**, cikk–beszállító kapcsolat és átfutási idő **nincs**, beszerzési javaslat **nincs**; a Purchasing nyitott szerződés-igénye az Architekt felé: a `StockMovementInput` egységköltséggel (a készletértékeléshez).
- **Csomagok:** a terv 5. pontjának csomagtáblájában a gyártás **nem szerepel** (T1). A Purchasing az Üzlet csomagtól érhető el (`Entitlements::hasModule('purchasing')`).
- **Események és outbox:** a modulok eseményei a legfelső tranzakció commitja után mennek ki (`afterCommit`), `toAuditContext()` metódussal; **tranzakciós outbox a tárban nincs** (a `modules/`, `app/`, `config/` alatt nincs ilyen osztály vagy tábla).
- **Minták, amelyeket a modul követ:** állapotgép, sorszám és idempotens állapotváltás a Purchasing rendelésnél (`PurchaseOrders`, `purchasing_order_sequences`); többsoros, visszagördülő készletírás a Purchasing áruátvételnél és az Inventory átvezetésnél (termékazonosító szerinti rendezés holtpont ellen); bérlő-purge (`TenantDataPurger`), megőrzési szabály (`RetentionRuleSource`), import célpont (`ImportTarget`), jogosultsági mátrix ([`permissions.md`](../../permissions.md)).

## 4. Anyagjegyzék (receptúra)

### 4.1 Szerkezet

- Egy anyagjegyzék egy **kimenő termékhez** tartozik (bármely terméktípus lehet kimenet, de alapanyagnál a felület figyelmeztet), és egy **tételméretre** (`output_quantity`, pl. 1 db, 12 db, 10 kg) adja meg a komponenseket. A tételméret miatt a kis mennyiségek is leírhatók három tizedessel (pl. 1000 db-ra 0,350 kg), az Inventory `decimal(12,3)` pontosságával egyezően.
- **Sor:** komponens termék, mennyiség a komponens saját (készlet-) mértékegységében, **veszteségszázalék** (0–99,99%), megjegyzés. Egy komponens egy anyagjegyzékben egyszer szerepel. A kimenő termék nem lehet a saját komponense.
- **Szükséglet:** `nettó = sor mennyisége × (gyártandó mennyiség / tételméret)`; `bruttó = nettó × (1 + veszteség%)`, ezredre **felfelé** kerekítve (a hiány ne a kerekítésből adódjon). A számítás egész ezredrészben történik, lebegőpont nélkül (az Inventory `Services\Quantity` mintája; a Manufacturing saját értékobjektumot kap, mert más modul belső osztálya nem használható).
- **Kihozatal:** a tételméret a tervezett jó mennyiség. A tényleges kihozatal a készrejelentéseknél derül ki (jó + selejt), a riport a tervezetthez méri (15. pont).
- **Helyettesítők:** soronként rendezett lista (termék, átváltási szorzó a sor mennyiségére, pl. 1,1). A helyettesítő **nem automatikus**: a készrejelentéskor a felhasználó választja, a rendszer csak felajánlja, ha az eredeti komponens nem elég (T15 az automatikus választásról). A helyettesítő költsége a tényleges termék költsége.
- **Melléktermék (M5):** az anyagjegyzék további kimenetei (termék, mennyiség a tételméretre, költségmegosztás bázispontban; az összes melléktermék megosztása legfeljebb 100%, a maradék a fő terméké).
- **Többszintű anyagjegyzék:** a komponens lehet félkész termék, amelynek saját anyagjegyzéke van. Aktiváláskor **körkörösség-ellenőrzés** fut az aktív verziókon (A → B → A tilos), a mélység legfeljebb 10 szint. A félkész termék gyártása **külön rendelés**; a szülő rendelés a félkész terméket készletből veszi (az automatikus alrendelés: T14).
- **Költségadatok az anyagjegyzéken** (9. pont): munkaidő percben a tételméretre, tételenkénti fix munka- és rezsiköltség; az óradíjak a bérlő beállításai.

### 4.2 Verziózás

- Állapotok: `draft` (szerkeszthető) → `active` → `archived`. **Az aktív verzió tartalma nem módosítható**: a módosítás új piszkozat-verziót hoz létre a másolatából (`version` + 1). Így a régi rendelések és a költségriportok visszakereshetők.
- Érvényesség: `valid_from` (kötelező aktiváláskor, alapból ma), `valid_to` (nullable). Egy termékhez egy napra **legfeljebb egy aktív verzió** érvényes; az új verzió aktiválása az előző `valid_to` mezőjét az új `valid_from` előtti napra zárja (ugyanabban a tranzakcióban, a termék anyagjegyzékeinek zárolásával). Jövőbeli `valid_from` megengedett (előre ütemezett receptúraváltás).
- A rendelés a **kiadáskor** (`released`) pillanatképet készít a sorokról (5. pont); a később aktivált verzió a már kiadott rendelést nem változtatja meg.
- Aktiválás feltételei: legalább egy sor; minden komponens látható és nem archivált termék; nincs körkörösség; a tételméret pozitív. Archivált komponenst tartalmazó aktív anyagjegyzékre a lista figyelmeztet (a Catalog `ProductArchived` eseményéből), új rendelés kiadása ilyenkor 422.
- Törlés: csak piszkozat törölhető; aktív és archivált verzió megmarad (rendelés hivatkozhat rá).

## 5. Gyártási rendelés: állapotgép

```
planned ──release──▶ released ──start / első készrejelentés──▶ in_progress
   │                    │                                         │
   │ cancel             │ cancel                 készrejelentés (jó > 0, marad még)
   ▼                    ▼                                         ▼
cancelled ◀──cancel── (nincs készrejelentés)            partially_completed
                                                                  │
                          utolsó készrejelentés vagy „lezárás hiánnyal”
                                                                  ▼
                                                               closed
```

| Állapot | Kód | Jelentés | Megengedett |
|---|---|---|---|
| tervezett | `planned` | piszkozat: termék, mennyiség, telephely, határidő; szerkeszthető, készletre nincs hatása, a hiánylistában „tervezettként” külön látszik | szerkesztés, kiadás, megszakítás |
| kiadott | `released` | az anyagjegyzék pillanatképe rögzült, a komponens-szükséglet lekötöttként számít (7.4); már csak a határidő és a megjegyzés szerkeszthető | indítás, készrejelentés, megszakítás |
| folyamatban | `in_progress` | a munka elindult (kézi indítás vagy az első, csak anyagot vagy selejtet tartalmazó készrejelentés), jó mennyiség még nincs | készrejelentés, megszakítás (csak ha nincs készrejelentés), lezárás hiánnyal |
| részben kész | `partially_completed` | legalább egy jó mennyiségű készrejelentés van, és a kész mennyiség kisebb a tervezettnél | készrejelentés, lezárás hiánnyal, visszavonás |
| lezárt | `closed` | végállapot: a kész mennyiség elérte a tervezettet, vagy a Vezető a hiányzó részt lemondta („lezárás hiánnyal”, kötelező indokkal) | készrejelentés visszavonása (a rendelés ettől nem nyílik újra automatikusan, T16) |
| megszakított | `cancelled` | végállapot: készrejelentés nélkül megszakítva, kötelező indokkal | – |

Szabályok:

- Minden állapotváltás egy tranzakcióban, a rendelés sorának zárolásával (`lockForUpdate`) fut, és **idempotens**: az ismételt hívás a már elért állapotot adja vissza, új esemény, audit és időbélyeg nélkül (a Purchasing rendelés mintája). Érvénytelen átmenet: `InvalidProduction` `invalid_order_transition`, HTTP 422.
- **Megszakítani csak készrejelentés nélküli rendelést lehet.** Ha már van könyvelt készrejelentés, a rendelés „lezárás hiánnyal” zárható, vagy a készrejelentések egyenként visszavonhatók (8.6), utána megszakítható.
- Kiadáskor: az aznap érvényes aktív anyagjegyzék-verzió sorai `manufacturing_order_components` sorokká másolódnak (bruttó szükséglet a rendelés mennyiségére, veszteséggel); a termék, a komponensek és a telephely aktív; ha nincs érvényes aktív verzió: 422 (`no_active_bom`). A kiadás **nem ellenőrzi kötelezően a készletet** (hiánnyal is kiadható, a hiány a rendelésen és a hiánylistán látszik); a készlet a készrejelentéskor dönt.
- Sorszám: bérlőnként 1-től növekvő `number` (`manufacturing_order_sequences`, zárolt sorból), megjelenítve `GY-000001` formában (a formátum javaslat, T12).
- **Egyszerű összeszerelés módban** a felület egy űrlapot mutat („Összeszerelés”: termék, mennyiség, telephely): a szolgáltatás egy tranzakcióban létrehozza, kiadja, készre jelenti és lezárja a rendelést. Ugyanaz a kódút és ugyanazok a táblák, így a riportok és a visszavonás azonosak.
- Túlgyártás (a kész mennyiség meghaladná a tervezettet): alapból tilos (`over_completion`), a rendelés mennyisége előbb növelhető (T7).

## 6. Készrejelentés: anyagfelhasználás és késztermék-bevételezés

A terv szabálya: a készlet fogyasztását a gyártás **a lezáráskor könyveli, nem előre**. Ez a terv ezt úgy értelmezi, hogy **minden készrejelentés egy önálló, lezárt könyvelés** (a részleges gyártás miatt több is lehet egy rendelésen), előzetes anyagkiadás (raktárból a műhelybe) pedig nincs. Ha a Tulajdonos külön anyagkiadási lépést kér, az új szelet (T8 megjegyzése).

### 6.1 Egy készrejelentés tartalma

- **jó mennyiség** (≥ 0), **selejt mennyiség** (≥ 0), a kettő közül legalább az egyik pozitív, vagy legalább egy anyagsor szerepel;
- **anyagsorok:** alapból a rendelés komponenseiből arányosan számolt mennyiség a (jó + selejt) mennyiségre (visszavezetés, „backflush”); valódi gyártás módban soronként felülírható a tényleges fogyás, választható helyettesítő, megadható tételszám (különben FEFO); a tervezett fölötti rész `loss` (veszteség) jelölést kap;
- **kimenet:** a késztermék tételszáma és szavatossági ideje (opcionális; javasolt alapérték a rendelés száma és a dátum, T12), valódi gyártás módban a tényleges munkaidő percben;
- **melléktermékek** (M5): az anyagjegyzék szerinti arányos mennyiség, felülírható;
- **műveletkulcs** (`operation_key`, a kliens generálja): a dupla beküldés ellen; ugyanazzal a kulccsal a második kérés az első eredményét adja vissza.

### 6.2 Könyvelés az Inventoryban (egy tranzakció)

1. A rendelés sorának zárolása; állapot- és mennyiség-ellenőrzés.
2. Az anyagsorok **termékazonosító szerint rendezve** (holtpont ellen, az átvezetés mintája) egy-egy negatív mozgást kapnak a rendelés telephelyén a `StockLedger::record()` szerződésen át, `ProductionConsumption` okkal (szerződés-igény, 13. pont), a megadott tételekkel vagy FEFO szerint.
3. A jó mennyiség egy pozitív `ProductionOutput` mozgást kap a késztermékre, a megadott tétellel; a melléktermékek ugyanígy.
4. A selejt késztermék **nem kerül készletre**: a hozzá felhasznált anyag fogy, kimenő mozgás nincs; a selejt mennyisége és költsége a készrejelentésen marad (T5).
5. A mozgások azonosítója és a ténylegesen kiosztott tételek (a `StockMovementData::$lots` válaszból) a `manufacturing_completion_lines` és `…_line_lots` sorokba kerülnek: ez a tételkövetés forrása.
6. Költségszámítás (9. pont), a rendelés összesítőinek és állapotának frissítése.
7. Bármely hiba (elégtelen készlet, inaktív telephely, ismeretlen vagy lejárt tétel, túlcsordulás) esetén **az egész készrejelentés visszagördül**; a válasz 422, és komponensenként felsorolja a hiányt (szükséges, elérhető).
8. Commit után: `ProductionCompleted` esemény és audit; az Inventory a saját `StockChanged` eseményeit mozgásonként kiadja.

A késztermék ugyanarra a telephelyre érkezik, ahonnan az anyag fogy; külön cél-telephely az Inventory átvezetésével oldható meg (külön kimeneti telephely: későbbi bővítés, a rendelésen a mező nullable-ként előkészíthető).

### 6.3 Negatív készlet

Az Inventory ma tiltja a negatív készletet. A terv 24. pontja megengedi, hogy a bérlő beállítása szerint a gyártás negatívba vihesse a komponenst („de csak naplózva és jelezve”). **Javaslat (T3): az első kiadásban tilos**, a készrejelentés hiány esetén nem könyvelhető, mert (a) a negatív komponenskészlet az önköltséget is meghamisítja (nincs miből árat venni), (b) az `allowNegative` ma kizárólag a POS offline szinkroné, kiterjesztése az Architekt döntése. Ha a Tulajdonos kéri, külön szelet: bérlői beállítás, a készrejelentésen `negative_stock` jelölés, audit és figyelmeztető lista, mint a POS offline megőrzött eladásainál.

### 6.4 Lejárt és archivált komponens

- A `ProductionConsumption` a kiadás (`Issue`) szabályát követi: **lejárt tételből nem vesz**, sem FEFO-val, sem név szerint (T15, ha a Tulajdonos másként dönt). A lejárt készlet a hiánylistában nem számít elérhetőnek.
- Archivált termék komponensként fogyasztható (a maradék felhasználható, az Inventory csökkentő mozgást enged), késztermékként nem gyártható (a növelő mozgást az Inventory `ProductNotInCatalog`-gal elutasítja).

### 6.5 Részleges gyártás

Egy rendelésre több készrejelentés adható; a rendelés `completed_quantity` és `scrapped_quantity` mezője összegez, a komponenseknél a `consumed_quantity`. A hátralévő szükséglet = bruttó szükséglet − felhasznált (nem megy nulla alá). Az utolsó készrejelentés, amellyel a kész mennyiség eléri a tervezettet, a rendelést lezárja.

### 6.6 Visszavonás

A lezárt készrejelentés **nem törlődik és nem módosul**. A visszavonás új, `reversal` típusú készrejelentés, amely az eredeti minden mozgását ellenkező előjellel könyveli (`ProductionReversal` ok), ugyanazokra a tételekre, az eredeti költségekkel. Feltételek: a késztermék (és melléktermék) visszavonandó mennyisége még készleten van az adott tételben (különben `InsufficientStock` / `InsufficientLotStock`, 422); egy készrejelentés egyszer vonható vissza; kötelező indok. A rendelés összesítői csökkennek; a lezárt rendelés állapota nem változik (T16).

## 7. Készletkép: szükséglet, lekötés, összeszerelhető mennyiség

- **Szükséglet rendelésenként:** a kiadott rendelés komponenssorainak hátralévő mennyisége.
- **Lekötött mennyiség (7.4):** komponens × telephely szerint a nyitott (`released`, `in_progress`, `partially_completed`) rendelések hátralévő szükséglete. Ez a Manufacturing saját tábláiból számolt érték; az Inventoryban nincs foglalás, tehát a lekötés **nem akadályozza meg**, hogy a kassza vagy egy másik mozgás elvigye a készletet („puha” lekötés, T8). A terv „nyitott eladás” tagja a Channels rendelés-tárával jön, most nincs forrása.
- **Szabad mennyiség:** `StockLedger` szerinti készlet − lejárt tételek − lekötött mennyiség.
- **Összeszerelhető mennyiség** (a terv példája): a legszűkebb komponens szabad mennyiségéből számolva, egy szinten (a félkész komponens a saját készletével számít, nem bontódik tovább). `Contracts\AssemblableQuantity` szerződésként is elérhető lesz (a POS „eladható mennyiség” kijelzéséhez, M9).
- A számítás lekérdezéskor fut (a rendelések és az Inventory szerződése alapján), saját vetített tábla nélkül. Ha a terheléses mérés lassúnak mutatja, a `StockChanged` figyelésével frissített vetítés bevezethető (kockázat, 17. pont).

## 8. Purchasing-integráció: hiánylista és beszerzési javaslat

- **Hiánylista (M7):** komponens × telephely: szabad készlet, lekötött, hiány, a legkorábbi érintett rendelés határideje, az érintett rendelések. A többszintű bontás (a terv követelménye): a félkész termék hiánya az aktív anyagjegyzékén át alapanyag-szükségletté bontható (nézetváltó: „félkész szinten” / „alapanyagig bontva”).
- **Javaslat a Purchasingnak:** a Manufacturing `Contracts\MaterialRequirements` szerződése adja a hiánysorokat (termék, telephely, mennyiség, mikorra). A hiánylistáról a Vezető kijelölt sorokból **beszerzési rendelés piszkozatot** kérhet: ez a Purchasing egy új szerződésén át megy (szerződés-igény: `Purchasing\Contracts\PurchaseOrderDrafting`), a beszállítót a felhasználó választja. A piszkozatot a Purchasing saját felületén kell megrendelni: **a döntés emberé**, automatikus rendelés nincs.
- Feltételek: a bérlő csomagjában van Purchasing (`Entitlements::hasModule('purchasing')`), a `purchasing.orders` flag be van kapcsolva, és a felhasználónak van `purchasing.manage` joga; különben a gomb nem látszik, a hiánylista CSV-ben exportálható.
- **Ami a Purchasing oldalán hiányzik, ezért az M7 csak részben teljesítheti a tervet:** (a) cikk–beszállító kapcsolat és átfutási idő (a rendelési pont számításához), (b) a megrendelt, de még be nem érkezett mennyiség megbízható forrása (a bevételezés rendeléshez kötése, PR2). Amíg ezek nincsenek, a javaslat a hiányt mutatja, a „már megrendelve” oszlop és a rendelési pont nélkül. Ezek a Purchasing saját szeletei.
- Az AI-alapú javaslat (a terv említi) az AI modul után jön, nem része ennek a tervnek.

## 9. Önköltség-számítás

### 9.1 Összetevők (a terv döntése: komponensek + munkabér + rezsi)

| Elem | Forrás | Számítás |
|---|---|---|
| Anyag | a készrejelentés anyagsorai | Σ (felhasznált mennyiség × a komponens egységköltsége a könyvelés pillanatában) |
| Munka | a bérlő óradíja (`manufacturing.labor_rate_per_hour`) és az anyagjegyzék | tényleges (vagy tervezett) perc / 60 × óradíj + tételenkénti fix munkaköltség arányosan |
| Rezsi | a bérlő rezsi-óradíja (`manufacturing.overhead_rate_per_hour`) és az anyagjegyzék | perc / 60 × rezsi-óradíj + tételenkénti fix rezsi arányosan |
| Melléktermék-jóváírás (M5) | az anyagjegyzék megosztása | az összköltség megosztás szerinti része a melléktermék bekerülési értéke, a többi a fő terméké |

- **Egységköltség** = a fő termékre jutó összköltség / jó mennyiség. A selejtre jutó költség alapból a jó darabokat terheli (T5).
- Minden összeg a bérlő pénznemében, nettó, a Core `Money` szabályai szerint, a legkisebb egységben, egész számként tárolva. Az **egységköltség** négy tizedessel tárolódik (`decimal(18,4)` a legkisebb egységben), mert a filléres komponens egész forintra kerekítve torzítana; az összegek a sor végén kerekednek (HalfUp). Devizás komponensár nincs (a Purchasing ma a bérlő pénznemében dolgozik).
- A költség a készrejelentésen **pillanatkép**: a későbbi árváltozás nem írja át; a visszavonás az eredeti összegeket fordítja meg.
- **Tervezett költség** (előkalkuláció): az anyagjegyzék-szerkesztőben és a rendelésen a pillanatnyi komponensárakból, a tényleges költséggel összevetve (15. pont).

### 9.2 A komponens egységköltsége: a készletértékelés hiánya

A megbízás szerint az anyagköltség „a meglévő készletértékelés szerint” (átlagár vagy FIFO) számolódna. **A tárban ma nincs készletértékelés** (ellenőrzött: az Inventory nem tárol árat; a Purchasing nyitott feladata a „Készletértékelés (súlyozott átlag, FIFO)”). A terv ezért egy belső `ComponentCostSource` felület mögé teszi az árforrást, két megvalósítással:

| Lépcső | Árforrás | Feltétel | Megjegyzés |
|---|---|---|---|
| 1. (M6) | a Catalog `purchasePriceNet` értéke (utolsó ismert beszerzési ár); saját gyártású komponensnél az utolsó készrejelentés egységköltsége | ma teljesül | **közelítő önköltség**: a felület és a riport „becsült (katalógusár alapján)” jelöléssel mutatja; ár nélküli komponens: a költség hiányos (`cost_incomplete` jelölés), nem nulla |
| 2. (az Inventory értékelési szelete után) | az Inventory készletértéke a választott módszerrel | Architekt + Inventory/Purchasing szelet (13. pont) | a gyártott termék bekerülési egységköltsége a `ProductionOutput` mozgással az értékelésbe kerül |

A módszer (mérlegelt átlagár vagy FIFO) **számviteli politikai döntés**, a Tulajdonosé a könyvelővel (T2). Javaslat: mozgó mérlegelt átlagár telephelytől független, bérlő × termék szinten, mert egyszerű, a tétel nélküli készlettel is működik, és a FIFO a mai modellben csak a tétellel (LOT) vett készletre lenne pontos. A tételes (LOT-onkénti) tényleges ár későbbi bővítés.

### 9.3 Mit ír vissza a költség

- A gyártott termék Catalog-beli `purchase_price_net` mezőjét a modul **nem írja át automatikusan** (T13); az utolsó gyártási egységköltség a termék anyagjegyzék-oldalán és a riportban látszik (a terv: „a riportban látszik”).
- Hogy a rezsi a készlet mérlegértékének része lehet-e, vagy csak vezetői információ, **a könyvelővel megerősítendő** (T6); a modul a három elemet külön tárolja, így mindkét értelmezés előállítható.

## 10. Eladáskori komponens-fogyasztás (a terv döntése, M9)

A terv döntése: ha a készárunak van anyagjegyzéke, az eladás visszavezeti a komponensek fogyását; bérlőnként nem kapcsolható ki, csak termékenkénti kivétel van.

**Pontosítást kér (T4):** a készletre gyártott terméknél (gyártási rendeléssel készült, készleten van) az eladáskori visszavezetés **kétszer fogyasztaná** a komponenst (egyszer a gyártáskor, egyszer az eladáskor). Javaslat: az anyagjegyzéken termékenkénti `fulfilment` mező, két értékkel: `make_to_stock` (az eladás a késztermék készletét csökkenti, komponens nem fogy; valódi gyártás módban ez az alapérték) és `assemble_on_sale` (a terméknek nincs saját készlete, az eladás a komponenseket fogyasztja; egyszerű összeszerelés módban a csomag-jellegű termék alapértéke). Ez a terv „termékenkénti kivétel” mondatának értelmezése, nem új döntés.

Megvalósítás (vázlat, a POS ügynökkel és az Architekttel együtt): az eladás a készletkiadás előtt a Manufacturing `Contracts\SaleComponentResolver` szerződésétől megkérdezi, hogy a termék helyett mely komponensek és mennyiségek fogynak; a POS ezeket adja ki a saját tranzakciójában. A visszáru ugyanezt fordítva. Az offline szinkron (`allowNegative`), a kasszán mutatott eladható mennyiség (`AssemblableQuantity`) és a Channels készletszinkron ugyanerre épül. Ez a legnagyobb modulközi szelet, ezért a végére kerül, külön flag mögé.

## 11. Invoicing, NAV, számvitel

- **Közvetlen kapcsolat nincs** (a terv 24. pontja): a gyártás nem állít ki számlát, nem küld adatot a NAV Online Számla rendszerbe és a nyugtaadat-szolgáltatásba (ReceiptData). A gyártott termék eladása ugyanúgy megy a POS-on és az Invoicingon át, mint a beszerzett terméké; a számlán a késztermék szerepel, a komponensek nem.
- **Közvetett hatás:** (a) a késztermék ÁFA-kulcsa és eladási ára a Catalogból jön, független a komponensekétől; (b) az önköltség az árrés- és készletérték-riportok bemenete (Reports), a könyvelésbe nem megy át automatikusan (könyvelési export nincs); (c) a gyártási rendelés és a készrejelentés **belső készletbizonylat**: sorszámozott, módosíthatatlan, ellentételezéssel javítható, auditált.
- **Megőrzés:** a készrejelentés készletmozgást megalapozó bizonylat, ezért a javaslat a számviteli megőrzési idő (`manufacturing.completions` szabály, mint a `purchasing.receipts`); a besorolást a könyvelővel meg kell erősíteni (T12, a D6 kör része).
- Jövedéki, élelmiszer-nyomonkövetési és hatósági nyilvántartási kötelezettséget a modul nem teljesít (2.2).

## 12. Adatmodell

Előtag: `manufacturing_`. Minden tábla `tenant_id`-t hordoz (FK → `tenants`, cascade), a modellek a `BelongsToTenant` traitet használják, minden index `(tenant_id, …)` kezdetű, a szülő–gyerek kapcsolat **kompozit bérlői idegen kulcs** (`(tenant_id, parent_id)` → `(tenant_id, id)`), ahogy az Inventory és a Purchasing tábláinál. **Más modul táblájára nincs adatbázis-FK** (`product_id`, `location_id`, `stock_movement_id`, `actor_id` egyszerű egész; a létezést a szerződés ellenőrzi íráskor). Mennyiség: `decimal(12,3)`; pénz: előjel nélküli (vagy visszavonásnál előjeles) `bigint` a legkisebb egységben, mellette `currency_code`; egységköltség: `decimal(18,4)`. Csak bővítő (új tábla) migrációk, `utf8mb4`.

| Tábla | Fő oszlopok | Kulcsok és indexek |
|---|---|---|
| `manufacturing_boms` | `product_id`, `version`, `status` (20), `name` nullable, `output_quantity`, `valid_from` date nullable, `valid_to` date nullable, `fulfilment` (20), `labor_minutes` int nullable, `labor_cost_fixed`, `overhead_cost_fixed` bigint nullable, `currency_code`, `note`, `actor_id`, `activated_at`, `archived_at`, időbélyegek | egyedi `(tenant_id, id)`, `(tenant_id, product_id, version)`; index `(tenant_id, product_id, status, valid_from)`, `(tenant_id, status, id)` |
| `manufacturing_bom_lines` | `bom_id`, `line_no`, `component_product_id`, `quantity`, `loss_basis_points` (0–9999), `note` | FK `(tenant_id, bom_id)` cascade; egyedi `(tenant_id, bom_id, component_product_id)`, `(tenant_id, id)`; index `(tenant_id, component_product_id)` (hol használt) |
| `manufacturing_bom_line_substitutes` | `bom_line_id`, `substitute_product_id`, `ratio` `decimal(9,4)`, `priority` | FK `(tenant_id, bom_line_id)` cascade; egyedi `(tenant_id, bom_line_id, substitute_product_id)`; index `(tenant_id, substitute_product_id)` |
| `manufacturing_bom_outputs` (M5) | `bom_id`, `product_id`, `quantity`, `cost_share_basis_points` | FK `(tenant_id, bom_id)` cascade; egyedi `(tenant_id, bom_id, product_id)` |
| `manufacturing_orders` | `number`, `status` (24), `product_id`, `bom_id`, `bom_version`, `location_id`, `planned_quantity`, `completed_quantity`, `scrapped_quantity`, `due_on` date nullable, `currency_code`, `material_cost`, `labor_cost`, `overhead_cost` bigint, `cost_incomplete` bool, `note`, `close_reason` nullable, `actor_id`, `released_at`, `started_at`, `closed_at`, `cancelled_at`, időbélyegek | egyedi `(tenant_id, id)`, `(tenant_id, number)`; FK `(tenant_id, bom_id)` restrict; index `(tenant_id, status, due_on, id)`, `(tenant_id, product_id, id)`, `(tenant_id, location_id, status)` |
| `manufacturing_order_components` | `order_id`, `line_no`, `component_product_id`, `required_quantity` (bruttó), `consumed_quantity`, `loss_basis_points`, `bom_line_id` nullable | FK `(tenant_id, order_id)` cascade; egyedi `(tenant_id, order_id, component_product_id)`, `(tenant_id, id)`; index `(tenant_id, component_product_id, order_id)` (lekötés, hiánylista) |
| `manufacturing_order_sequences` | `tenant_id` (elsődleges kulcs), `next_number` | – |
| `manufacturing_completions` | `order_id`, `sequence` (rendelésen belül), `type` (`completion`, `reversal`), `reverses_id` nullable, `good_quantity`, `scrap_quantity`, `lot_number` nullable (64), `expires_on` nullable, `labor_minutes` nullable, `material_cost`, `labor_cost`, `overhead_cost` előjeles bigint, `unit_cost` `decimal(18,4)` nullable, `cost_source` (20), `cost_incomplete`, `operation_key` (64), `reason` nullable, `actor_id`, `occurred_at`, időbélyegek | FK `(tenant_id, order_id)` restrict; egyedi `(tenant_id, id)`, `(tenant_id, operation_key)`, `(tenant_id, order_id, sequence)`, `(tenant_id, reverses_id)` (egy visszavonás); index `(tenant_id, occurred_at, id)` |
| `manufacturing_completion_lines` | `completion_id`, `kind` (`consumption`, `loss`, `output`, `by_product`), `product_id`, `quantity` előjeles, `order_component_id` nullable, `substitute` bool, `stock_movement_id`, `unit_cost` `decimal(18,4)` nullable, `cost` előjeles bigint nullable | FK `(tenant_id, completion_id)` restrict; egyedi `(tenant_id, id)`; index `(tenant_id, completion_id, id)`, `(tenant_id, product_id, completion_id)` |
| `manufacturing_completion_line_lots` | `completion_line_id`, `lot_number` (64), `expires_on` nullable, `quantity` előjeles | FK `(tenant_id, completion_line_id)` restrict; index `(tenant_id, lot_number, completion_line_id)` (tételkövetés) |

Megjegyzések:

- A `manufacturing_completions` és gyerektáblái **változhatatlanok** (nincs módosító és törlő végpont; a modell szintjén is tiltott az update, kivéve a bérlő-purge-ot).
- Valódi gyártás mód későbbi táblái (M10, csak vázlat): `manufacturing_bom_operations`, `manufacturing_order_operations` (lépés, tervezett és tényleges idő), `manufacturing_quality_checks` (elfogadott, selejt, újramunka). Ezek új táblák lesznek, a fentieket nem módosítják.
- A bérlői beállítások (`manufacturing.mode`, `manufacturing.default_location_id`, `manufacturing.labor_rate_per_hour`, `manufacturing.overhead_rate_per_hour`, `manufacturing.over_completion_percent`) a Core bérlői beállításaiba kerülnek a `module.json` `settings` sémájával; a Core beállítás-séma pontos formája **ellenőrizendő** (a Core `details.md` szerint a `settings` kulcsot még egyik modul sem használja). Ha nem alkalmas, saját `manufacturing_settings` tábla (bérlőnként egy sor).
- **Bérlő-purge:** `ManufacturingDataPurger` (`TenantDataPurger`), a `RESTRICT` kulcsok miatt ebben a sorrendben: tétel-sorok, készrejelentés-sorok, készrejelentések, rendelés-komponensek, rendelések, sorszám, anyagjegyzék-gyerekek, anyagjegyzékek. Az Inventory és a Catalog purge-a előtt fut (adatbázis-függés nincs, a sorrend a hivatkozott azonosítók miatt logikai). A purger az első táblával együtt készül (M2), és szeletenként bővül.
- **Hivatkozás-védelem:** a termék törlését (Catalog) és az import visszavonását a meglévő hivatkozás-védő minta (`StockReferenceGuard`, `PurchaseReferenceGuard`) szerint a Manufacturing is jelzi, ha a termék anyagjegyzékben vagy rendelésben szerepel; a szerződés pontos neve **ellenőrizendő**.

## 13. Szerződések, események, outbox, audit

### 13.1 A modul által használt meglévő szerződések (változtatás nélkül)

`Catalog\Contracts\ProductCatalog` (`findMany`, `findBySku`, `search`), `ProductData`, `ProductType`; `Inventory\Contracts\StockLedger`, `StockLots`, `LocationDirectory`, `StockMovementInput` (`lots`), a hibák (`InsufficientStock`, `InsufficientLotStock`, `InvalidStockLot`, `InactiveLocation`, `ProductNotInCatalog`, `StockQuantityOverflow`); Core: `Entitlements`, feature flag, `AuditLog`, `Money`, `TenantDataPurger`, `RetentionRuleSource`, `ImportTarget`, a személyes adat forrás- és törlő-szerződései.

### 13.2 A modul által kiadott szerződések (`Manufacturing\Contracts`)

| Szerződés | Tartalom | Ki használja |
|---|---|---|
| `BomDirectory` | `activeFor(productId, on)`, `find(id)`, `whereUsed(componentProductId)`; `BomData`, `BomLineData` | Reports, Import, később POS |
| `ProductionOrderDirectory` | `find`, `open()`, `between(from, to)`; `ProductionOrderData`, `ProductionOrderStatus` | Reports |
| `MaterialRequirements` | `shortages(locationId = null)`, `reserved(productId, locationId)`; `MaterialShortage` | Purchasing (javaslat), Reports |
| `AssemblableQuantity` | `for(productId, locationId)` | POS, Channels (M9) |
| `SaleComponentResolver` | `resolve(productId, quantity, on)`: a termék helyett fogyó komponensek, vagy `null` | POS (M9) |
| `ManufacturingReportSource` | készrejelentések és költségek időszakra, tételsorok betöltése nélkül | Reports |
| `InvalidProduction` (`reason`) | `no_active_bom`, `bom_not_editable`, `bom_cycle`, `invalid_order_transition`, `over_completion`, `insufficient_components`, `already_reversed`, `unknown_product`, `inactive_location`, `amount_too_large` … | a modul HTTP rétege (422) |

Mindegyik az aktuális bérlőre szűr, bérlő-kontextus nélkül `MissingTenantContext`; szerződéses teszt jár hozzájuk.

### 13.3 Szerződés-igények (Architekt)

| # | Modul | Igény | Melyik szelet előfeltétele |
|---|---|---|---|
| A1 | Inventory | `StockMovementReason` három új értéke: `ProductionConsumption` (csak negatív, a kiadás szabályaival: lejárt tételből nem vesz), `ProductionOutput` (csak pozitív), `ProductionReversal` (mindkét irány, a lejárt tételbe visszatehet). A kézi mozgásűrlap nem fogadja (mint az átvezetés okait). Fordítások, riport-címkék. | M4 (M0-ban készül) |
| A2 | Inventory | Opcionális forráshivatkozás a `StockMovementInput`-on és a `StockMovementData`-n (`sourceType`, `sourceId`, additív, alapból `null`), hogy a készletmozgás-listából a gyártási bizonylat megnyitható legyen. Nélküle a `note` viszi a rendelés számát. | nem blokkol (M4 kényelmi) |
| A3 | Inventory (+ Purchasing) | Készletértékelés: egységköltség a bevételező mozgáson, a termék aktuális egységköltségének olvasó szerződése. A Purchasing már kérte (`modules/Purchasing/AGENTS.md`, „Szerződés-igények”); a Manufacturing ugyanerre épít. | M6 2. lépcsője |
| A4 | Purchasing | `PurchaseOrderDrafting` szerződés: piszkozat rendelés létrehozása sorokból (a beszállítót a hívó adja), forrásmegjegyzéssel. | M7 |
| A5 | Purchasing | Olvasó szerződés a megrendelt, még be nem érkezett mennyiségre termék × telephely szerint (a PR2 után), és a cikk–beszállító–átfutási idő adataira, ha elkészülnek. | M7 bővítése |
| A6 | POS (+ Inventory) | Az eladás és a visszáru készletkiadása a `SaleComponentResolver` szerint; az offline szinkron viselkedése. (A Manufacturing oldali szerződések, `SaleComponentResolver` és `AssemblableQuantity`, az M9-ben elkészültek; a POS-bekötés még nincs.) | M9 |
| A7 | Core | A `manufacturing` modul felvétele a csomagokba (T1 szerint) és a jogosultság-alapvonalba; a beállítás-séma (12. pont). | M0 |
| A8 | Reports | A gyártási riportok megjelenítése a `ManufacturingReportSource`-ból (a Reports ügynök szelete). | M8 után |

A Manufacturing ügynök ezeket a modul `AGENTS.md`-jében „Szerződés-igények” alatt is felveszi, amikor a modul váza elkészül (M0/M1).

### 13.4 Kiadott események (`Manufacturing\Events`)

Mind `final readonly`, a legfelső tranzakció commitja után megy ki, `toAuditContext()` metódussal, szabad szöveg és személyes adat nélkül:

- `BomChanged` (`action`: `created`, `updated`, `activated`, `archived`, `deleted`; `tenantId`, `bomId`, `productId`, `version`, `actorId`, `occurredAt`);
- `ProductionOrderChanged` (`action`: `created`, `updated`, `released`, `started`, `closed`, `cancelled`; `orderId`, `number`, `status`, `previousStatus`, `productId`, `locationId`, mennyiségek);
- `ProductionCompleted` (`completionId`, `orderId`, `productId`, `locationId`, jó és selejt mennyiség, költségek, `currencyCode`, a mozgások azonosítói);
- `ProductionReversed` (ugyanez, a visszavont készrejelentés azonosítójával);
- `MaterialShortageDetected` (M7; kiadáskor vagy sikertelen készrejelentéskor, komponensenként; értesítés csak akkor épül rá, ha a Core értesítési csatornája alkalmas, addig a hiánylista a jelzés).

Figyelt események: `Catalog\Events\ProductArchived` / `ProductDeleted` (az érintett aktív anyagjegyzékek megjelölése); az Inventory `StockChanged` eseményét a modul az első szeletekben **nem figyeli** (7. pont).

### 13.5 Outbox

A tárban nincs tranzakciós outbox; a modulok a commit utáni, folyamaton belüli eseményre építenek, és ez a terv is ezt követi. Következmény: ha a folyamat a commit és az esemény kiadása között áll le, az **audit bejegyzés és a figyelők elmaradhatnak**, a készlet és a bizonylat viszont konzisztens (egy tranzakcióban íródtak). A Manufacturing nem hív külső rendszert, ezért saját outbox nem indokolt. Ha a Channels (webshop-készlet) megbízható kézbesítést kér, az a közös eseményréteg kérdése (Architekt); a `ProductionCompleted` esemény tartalma ehhez elég (azonosítók, nem állapot-pillanatkép). A dupla feldolgozás ellen a készrejelentés `operation_key` kulcsa és az állapotváltások idempotenciája véd.

### 13.6 Audit

A saját eseményeit a `RecordManufacturingAudit` figyelő írja a Core audit naplójába: `manufacturing.bom.created|updated|activated|archived|deleted` (subject `manufacturing_bom`), `manufacturing.order.created|updated|released|started|closed|cancelled` (subject `manufacturing_order`), `manufacturing.completion.recorded|reversed` (subject `manufacturing_completion`), `manufacturing.settings.updated`. A kontextus azonosítókat, mennyiségeket, állapotot és összegeket visz; megjegyzést, indokszöveget és nevet nem. A készletmozgások auditját az Inventory adja (`inventory.stock.changed`).

## 14. Jogosultságok, csomag, feature flagek

### 14.1 Jogosultságok (javaslat; a `module.json` és a [`permissions.md`](../../permissions.md) `## manufacturing` szakasza együtt változik)

| Jogosultság | Tulajdonos | Vezető | Pénztáros | Könyvelő | Mit enged |
|---|---|---|---|---|---|
| `manufacturing.boms.view` | ✓ | ✓ | – | – | anyagjegyzékek és verziók olvasása |
| `manufacturing.boms.manage` | ✓ | ✓ | – | – | anyagjegyzék létrehozása, szerkesztése, aktiválása, archiválása |
| `manufacturing.orders.view` | ✓ | ✓ | – | ✓ | rendelések, készrejelentések, hiánylista, riportok olvasása |
| `manufacturing.orders.manage` | ✓ | ✓ | – | – | rendelés létrehozása, kiadása, megszakítása, lezárása; visszavonás; egyszerű összeszerelés |
| `manufacturing.orders.complete` | ✓ | ✓ | – | – | készrejelentés rögzítése kiadott rendelésre |
| `manufacturing.costs.view` | ✓ | ✓ | – | ✓ | költség- és önköltségadatok megjelenítése és exportja |
| `manufacturing.settings.manage` | ✓ | – | – | – | gyártási mód, óradíjak, alapértelmezett telephely |

- A Könyvelő csak `*.view` és `*.export` jogosultságot kaphat (a mátrix szabálya), ezzel a javaslat összhangban van. A költségadatok külön jogosultsága miatt a készrejelentést rögzítő munkatárs nem lát bért és önköltséget.
- Gyártó munkatárs: nincs ilyen beépített szerepkör; egyedi szerepkörrel (`orders.view` + `orders.complete`) megoldható, de az egyedi szerepkör csak Prémium és Barát csomagban szerkeszthető (T9).
- A készrejelentéshez nem kell külön Inventory-jogosultság: a mozgást a modul a szerződésen át írja, a kaput a Manufacturing jogosultsága adja (mint a Purchasing áruátvételnél).
- Minden végpont: `auth`, `verified`, `tenant`, `entitlement:manufacturing`, `feature:<flag>`, jogosultság; idegen bérlő erőforrása 404; a mátrix minden celláját HTTP-teszt ellenőrzi.

### 14.2 Csomag

A terv csomagtáblája nem tartalmazza a gyártást (T1). Javaslat: Üzlet, Prémium és Barát (a Purchasinggal egy szinten, mert a beszerzési javaslat arra épül). A `module.json` `requires`: `core`, `catalog`, `inventory`, `purchasing` (a terv szerint a modul az Inventoryra és a Purchasingra épül; a futásidejű elérhetőséget az Entitlements dönti el).

### 14.3 Feature flagek (mind alapból kikapcsolva, production-first)

| Flag | Tartalom | Szelet |
|---|---|---|
| `manufacturing.boms` | anyagjegyzék-kezelés | M2 |
| `manufacturing.orders` | gyártási rendelés, készrejelentés, egyszerű összeszerelés, visszavonás | M3–M5 |
| `manufacturing.costing` | önköltség megjelenítése és riportja | M6 |
| `manufacturing.purchase-suggestions` | hiánylista és beszerzési javaslat | M7 |
| `manufacturing.sale-consumption` | eladáskori komponens-fogyasztás, eladható mennyiség | M9 |
| `manufacturing.routing` | műveletek, minőségellenőrzés (valódi gyártás mód bővítése) | M10 |
| `import.boms` | anyagjegyzék-import (az Import modul flag-mintája szerint) | M11 |

Kikapcsolt flag mögött a végpont 404. Bekapcsolás először csak a pilot bérlőn (`ft:flag:enable … --tenant=<id> --reason=…`). A flagek törlésének tervezett kiadása a `details.md` „Nyitott feladatok” szakaszába kerül, amikor a funkció mindenkinél él (`ft-feature-flags`).

## 15. Riportok

A modul saját oldalain (M8), CSV-exporttal a meglévő minta szerint (pontosvessző, UTF-8 BOM, képlet-semlegesítés), a költségoszlopok csak `manufacturing.costs.view` joggal:

| Riport | Tartalom |
|---|---|
| Gyártási napló | készrejelentések időszakra: rendelés, termék, telephely, jó és selejt mennyiség, tétel, rögzítő |
| Kihozatal és selejt | termékenként: tervezett és tényleges kihozatal, selejtarány, veszteség a tervezett fölött |
| Komponens-fogyás | komponensenként: tervezett és tényleges felhasználás, helyettesítések |
| Önköltség | rendelésenként és termékenként: anyag, munka, rezsi, egységköltség, terv–tény eltérés, a „becsült” és „hiányos” jelöléssel |
| Nyitott rendelések | állapot, határidő, késés, hátralévő mennyiség (a „gyártási kapacitás” igény egyszerű formája; valódi kapacitásriport nem cél) |
| Hiánylista | lásd 8. pont |
| Tételkövetés | előre: egy alapanyag-tétel mely késztermék-tételekbe került; vissza: egy késztermék-tétel miből készült (a `completion_line_lots` alapján) |

A Reports modul (összesítő készletérték „gyártott és beszerzett” bontásban, a terv kérése) a `ManufacturingReportSource` szerződésből olvas, a saját szeletében (A8); a készletérték-bontás a készletértékelés (A3) után lehetséges.

## 16. Felület és fordítás

### 16.1 Oldalak (`/app/manufacturing/…`, Inertia `manufacturing/*`, JSON-válasz is, mint a többi modulnál)

- **Anyagjegyzékek** (`boms`): lista (kereső, állapot-szűrő, lapozás, a terméknevek egy `findMany` hívással); szerkesztő (termékválasztó a Catalog keresőjével, sorok, veszteség, helyettesítők, költségadatok, tervezett költség); verziótörténet és „új verzió”; „hol használt” nézet egy komponensre.
- **Rendelések** (`orders`): lista állapot és határidő szerint; részletező (komponensek: szükséges, felhasznált, szabad készlet, hiány; készrejelentések; költség); műveletek: kiadás, indítás, készrejelentés (párbeszédablak: jó, selejt, tétel, szavatosság, anyagsorok felülírása), lezárás hiánnyal, megszakítás, visszavonás.
- **Összeszerelés** (`assemble`): az egyszerű mód egyűrlapos folyamata, az összeszerelhető mennyiség kijelzésével.
- **Hiánylista** (`shortages`), **Riportok** (`reports/*`), **Beállítások** (a Beállítások → Gyártás pont: mód, alapértelmezett telephely, óradíjak), **Súgó** (`help`, en és hu).
- Egyszerű módban a menü: Összeszerelés, Összetevők, Előzmények; a rendelés-állapotok, a hiánylista és a költségfelülírás rejtve marad. A mód váltása adatot nem töröl.
- Hibák: a domain kivételek 422-es validációs hibák a megfelelő mezőn (`lines`, `quantity`, `order`), belső részlet nélkül; a hiány komponensenkénti listája a válaszban.
- Mennyiségbevitel: vesszős és pontos tizedesjel is (az Inventory űrlapjának szabálya), megjelenítés `Intl`-lel a felhasználó nyelvén.

### 16.2 Fordítás

`manufacturing::` névtér, `lang/en` és `lang/hu`, fájlok: `boms`, `orders`, `completions`, `shortages`, `reports`, `settings`, `help`, `permissions`, `import`, `errors`. Minden kulcs mindkét nyelven (`ft:i18n:check`), a szövegek a 2.3 pont szóhasználatát követik; a felületen a Vendolum név szerepel, a FountainTrade nem. Az állapotok, okok és hibakódok kulcs-alapúak (`label()`), az adatbázisban kód tárolódik.

## 17. Import, adatvédelem, tesztelés, kockázatok

### 17.1 Import

- **`import-v1`: nem releváns.** Az 1.x-ben nincs gyártási modul (a terv 2. pontja), nincs átveendő adat.
- **Anyagjegyzék-import (M11):** `Import\BomImportTarget` (`boms` célpont, a Core `ImportTarget` szerződése, `import.boms` flag, jog: `import.run` + `manufacturing.boms.manage`). Egy sor = egy komponenssor: kimenő termék cikkszáma, tételméret, komponens cikkszáma, mennyiség, veszteség. A sorok kimenő termékenként piszkozat-verzióvá állnak össze (aktiválás kézzel); ismeretlen cikkszám `unknown_product`, körkörösség az aktiváláskor derül ki. A többsoros csoportosítás az import-motor soronkénti modelljében **ellenőrizendő** (lehet, hogy a motor bővítését kéri).

### 17.2 Adatvédelem és megőrzés

- Személyes adat: a rögzítő (`actor_id`) és a szabad szöveges mezők (`note`, `reason`, `close_reason`). A munkaterület exportja és törlése (`TenantPersonalDataSource`, `TenantDataEraser`) ezeket kezeli; a felhasználó anonimizálásakor az azonosító marad (a többi modul mintája, **ellenőrizendő** a Core S7/S8 szabályai szerint).
- Megőrzési szabályok (`RetentionRuleSource`): `manufacturing.completions` (számviteli idő, javaslat, T12), `manufacturing.orders` és `manufacturing.boms` (amíg a bérlő fennáll). Lejárat után a szabad szöveg és a rögzítő anonimizálása (`ExpiredRecordAnonymizer` minta).
- Titok nincs a modulban; a költségadat üzleti titok jellegű, ezért külön jogosultság mögött van, és az audit kontextusba csak összeg kerül.

### 17.3 Tesztelési stratégia

| Réteg | Mit | Megjegyzés |
|---|---|---|
| Egységteszt | szükségletszámítás és kerekítés (ezred, felfelé), veszteség, tételméret-arány, körkörösség-keresés, állapotgép-átmenetek táblázatosan, költségszámítás (kerekítés, hiányos ár, selejt, melléktermék-megosztás), érvényességi átfedés | adatbázis nélkül, ahol lehet |
| Modulteszt (MariaDB) | készrejelentés a **valódi** Inventory főkönyvvel (nem mockolva): készletszintek, mozgások, tételek, FEFO, lejárt tétel, visszagördülés hiánynál, részleges gyártás, lezárás, visszavonás | `docker compose run --rm test` |
| HTTP-teszt | minden végpont: siker, 422 a megfelelő mezőn, 404 kikapcsolt flagnél és idegen bérlőnél, 403 jog nélkül; JSON és Inertia válasz | |
| Bérlő-elkülönítés | A bérlő nem látja és nem módosítja B anyagjegyzékét, rendelését, készrejelentését; B termékével vagy telephelyével nem hozható létre sor; a sorszámok függetlenek | kötelező (`ft-tenancy`) |
| Jogosultsági mátrix | a 14.1 tábla minden cellája | `PermissionMatrixTest` minta |
| Szerződéses teszt | a 13.2 minden szerződése, `MissingTenantContext` | |
| Idempotencia és verseny | ugyanaz az `operation_key` kétszer; kétszeri kiadás, lezárás, megszakítás; egyszeri visszavonás | valódi, két kapcsolatos párhuzamossági teszt az Inventoryban sincs: ez itt is kézi vagy halasztott, és **nem állítjuk kipróbáltnak** |
| Audit | minden állapotváltoztató művelet egy sort ír, szabad szöveg nélkül | DoD F4 |
| Purge és megőrzés | a purger minden táblát ürít, sorrendhiba nélkül; a megőrzési szabály megjelenik az `ft:retention:report`-ban | |
| Lekérdezésszám | a listák lekérdezésszáma független az elemszámtól (3 és 27 elem) | a Purchasing mintája |
| E2E (Playwright) | fő folyamat: anyagjegyzék → rendelés → készrejelentés → költség → hiánylista → riport → visszavonás, készlet ellenőrzése az Inventory oldalán; egyszerű összeszerelés | DoD F2; **az M12 záró szeletben fut** (Tulajdonosi koordinátori döntés (2026-12-13): az E2E az M12 záró szeletbe kerül) |

Elfogadási feltételek (minta; a teljes tábla szeletenként a `details.md`-be kerül, Adott / Amikor / Akkor formában):

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | aktív anyagjegyzék: 1 db kosár = 2 db A + 0,250 kg B (10% veszteség); készlet: A 10, B 1,000 | a Vezető 3 db-ot készre jelent | A készlete 4, B készlete 0,175, a kosáré 3; három mozgás, egy készrejelentés, audit | Teszt |
| 2 | ugyanaz, B készlete 0,500 | 3 db-ot készre jelent | 422, a válasz B hiányát mutatja (kell 0,825, van 0,500); készlet, rendelés és audit változatlan | Teszt |
| 3 | kiadott rendelés 10 db-ra | 4, majd 6 db-ot készre jelent | az első után `partially_completed`, a második után `closed`; a komponens-fogyás a kettő összege | Teszt |
| 4 | lezárt készrejelentés, a késztermékből már eladtak | visszavonja | 422, semmi nem változik | Teszt |
| 5 | A bérlő felhasználója | B bérlő rendelésére jelent készre | 404, B adata változatlan | Teszt |
| 6 | Pénztáros vagy Könyvelő | készre jelentene | 403 | Teszt (mátrix) |
| 7 | `manufacturing.orders` flag kikapcsolva | bármely rendelés-végpontot hív | 404 | Teszt |
| 8 | aktív anyagjegyzék | a sorát módosítaná | 422 (`bom_not_editable`); új verzió létrehozható | Teszt |

### 17.4 Kockázatok

| Kockázat | Hatás | Kezelés |
|---|---|---|
| Nincs készletértékelés | az önköltség csak becslés; a „gyártott készlet értéke” riport nem állítható elő | kétlépcsős árforrás (9.2), egyértelmű „becsült” jelölés; A3 és T2 |
| Kettős komponens-fogyasztás (gyártás + eladás) | hamis készlet | `fulfilment` mező (10. pont), T4; az M9 csak a döntés után indul |
| Puha lekötés | a kassza elviheti a gyártásra szánt anyagot | a hiánylista naprakész; kemény foglalás csak Inventory-szintű döntéssel (T8) |
| Holtpont és zárolás többsoros készrejelentésnél | sikertelen kérés | termék szerinti rendezés, az Inventory zárolási sorrendje (telephely → készletszint), tranzakció-újrapróbálás; valódi párhuzamossági teszt nincs |
| Egy mértékegység, három tizedes | kis mennyiségű összetevő nem írható le 1 db-ra | tételméret (4.1); átváltás: T11 |
| Modulközi függés (POS, Purchasing PR2, értékelés) | az M6 2. lépcsője, az M7 teljes tartalma és az M9 csúszhat | a szeletek úgy vannak vágva, hogy az M0–M5 és az M8 csak a meglévő szerződésekre épül |
| Hatókör-kúszás (MRP, kapacitás) | a modul nem készül el | a 2.2 nem-céljai; valódi gyártás mód bővítése külön flag mögött |
| Visszavonás lezárt időszakban | számviteli zárás utáni módosítás | időszakzárás ma nincs a rendszerben; a visszavonás új dátumú bizonylat, az eredeti nem változik; könyvelői megerősítés (T12) |
| Esemény elvesztése commit után (nincs outbox) | hiányzó audit sor | 13.5; a bizonylat és a készlet konzisztens marad |
| Kiadási hatókör: a D15 döntés szerint minden modul éles módban indul, a Manufacturing még nem létezik | elvárás-eltérés a pilotnál | T10: a modul a `2.0.0-alpha.1` után, flag mögött érkezik |

## 18. Nyitott tulajdonosi döntések (javaslattal)

Ezeket ügynök nem dönti el. A „Javaslat” oszlop felülírható alapértelmezés; a megvalósítás a jelölt szeletig nélkülük is haladhat.

| # | Kérdés | Javaslat | Mikor kell |
|---|---|---|---|
| T1 | Melyik csomagban érhető el a gyártás (a terv csomagtáblájában nincs)? | Üzlet, Prémium, Barát; nem külön fizetős kiegészítő | M0 |
| T2 | Készletértékelési módszer (mérlegelt átlagár vagy FIFO), és elfogadható-e addig a katalógusár alapú, „becsült” önköltség? | mozgó mérlegelt átlagár bérlő × termék szinten; addig becsült önköltség jelöléssel; a könyvelővel egyeztetve | M6 előtt |
| T3 | Mehet-e a komponens készlete negatívba gyártáskor (a terv bérlői beállításként megengedi)? | az első kiadásban nem; később külön szelet, jelöléssel és audittal | M4 előtt |
| T4 | Az „eladáskori automatikus fogyasztás” csak a készlet nélküli (eladáskor összeszerelt) termékre vonatkozik-e, a készletre gyártottra nem? | igen: termékenkénti `fulfilment` (`make_to_stock` / `assemble_on_sale`) | M2 (a mező), M9 (a működés) |
| T5 | A selejt költsége a jó darabokat terheli, vagy külön veszteségként jelenik meg? | a jó darabokat terheli (egyszerűbb, a teljes ráfordítás megjelenik az önköltségben); a riport külön is mutatja | M6 |
| T6 | A rezsi része-e a készlet értékének, vagy csak vezetői információ? | külön tárolva, a riport mindkét nézetet adja; a mérlegértékről a könyvelő dönt | M6; a könyvelő (D6) |
| T7 | Megengedett-e a túlgyártás a rendelés mennyiségén felül? | alapból nem; bérlői tűrés-százalék (alapérték 0) | M4 |
| T8 | Elég-e a „puha” lekötés (csak jelez), vagy kell kemény foglalás, illetve külön anyagkiadási lépés a gyártás előtt? | puha lekötés; a kemény foglalás és az anyagkiadás csak igény esetén, Inventory-szintű döntéssel | M3 |
| T9 | Ki jelenthet készre: kell-e beépített „Gyártó” szerepkör, vagy a Pénztáros is megkapja? | a Pénztáros nem; beépített új szerepkör helyett egyedi szerepkör, és a `manufacturing.orders.complete` jog a Vezetőnek; ha a pilot kéri, új beépített szerepkör (Core, Architekt) | M4 |
| T10 | Mikorra kell a modul: része-e a pilot indulásának (`2.0.0-alpha.1`)? | nem; flag mögött, a pilot alatt szeletenként, először egy gyártó pilot bérlőn | most |
| T11 | Kell-e mértékegység-átváltás (beszerzés zsákban, felhasználás kg-ban)? | az első kiadásban nem: a komponens a készlet-mértékegységében szerepel; az átváltás a Catalog bővíthető egységlistájával együtt dönthető el | M2 |
| T12 | A gyártási bizonylat számozása (`GY-000001`), az alapértelmezett tételszám képzése, és a készrejelentés számviteli megőrzése | bérlőnkénti folytonos sorszám, `GY-` előtag; tételszám: rendelésszám + dátum, felülírható; megőrzés a számviteli idő szerint | M3; megőrzés: könyvelő |
| T13 | A gyártott termék katalógus-beli beszerzési árát frissítse-e az utolsó gyártási önköltség? | nem automatikusan; a riport mutatja, kézi átvétel gombbal később | M6 |
| T14 | Félkész komponens hiányánál készüljön-e automatikusan alrendelés? | nem; a hiánylista felajánlja a rendelés létrehozását | M7 |
| T15 | Lejárt alapanyag-tétel felhasználható-e gyártásban; a helyettesítő választása lehet-e automatikus? | lejárt tétel nem használható; a helyettesítőt mindig ember választja | M4, M5 |
| T16 | Kell-e újramunka (selejt visszavétele javításra) és lezárt rendelés újranyitása? | az első kiadásban nem; az újramunka a minőségellenőrzéssel (M10) együtt | M10 |
| T17 | Mely pilot bérlők gyártanak, és melyik módban (egyszerű vagy valódi gyártás)? Ez dönti el a szeletek sorrendjét az M5 után. | – (a Tulajdonos ismeri a pilot bérlőket) | M5 előtt |

## 19. Ellenőrizendő (nem igazolt)

- A Core bérlői beállítás-sémája (`module.json` `settings`) alkalmas-e a gyártási beállításokra (12. pont).
- A termék-törlés és az import-visszavonás hivatkozás-védő szerződésének pontos neve és regisztrációja (12. pont).
- Az import-motor tud-e több sorból egy rekordot (anyagjegyzék-verziót) összeállítani (17.1).
- A személyes adat szerződései (S7, S8) mit várnak a rögzítő azonosítójától és a szabad szövegtől (17.2).
- A `StockLedger::record()` beágyazott tranzakcióban, egy külső tranzakción belül többször hívva a várt módon gördül vissza: a Purchasing áruátvétel ezt a mintát használja (a `details.md` szerint), de a Manufacturing saját tesztje kell rá.
- A hiánylista és a lekötés lekérdezés-idejű számításának sebessége nagy bérlőn (7. pont); mérés a terheléses teszt mintájára.
- A magyar számviteli szabályok a saját termelésű készlet értékelésére, az önköltségszámítás dokumentálására és a gyártási bizonylat megőrzésére: **a könyvelő válaszára vár**, ez a dokumentum jogi vagy számviteli állítást nem tesz.
- A ráfordítás-becslések (20. pont) korábbi szeletek méretéből vett becslések, mérés nincs mögöttük.

## 20. Fázisolt megvalósítási terv

Egy szelet = egy PR = egy ág (`module/manufacturing/<feladat>`, az Architekt szeleteinél külön ág). A becslés munkanap, egy ügynök-munkamenet és az átnézés együtt; a QA-javítások PR-ja nincs benne. Minden szelet: tesztek, jogosultsági mátrix, audit, en és hu fordítás, `details.md`, napló-bejegyzés, zöld `CI Gate`.

| Szelet | Tartalom | Flag | Függ | Becslés |
|---|---|---|---|---|
| **M0** (Architekt) | Inventory: `ProductionConsumption`, `ProductionOutput`, `ProductionReversal` ok (A1), opcionális forráshivatkozás (A2); Core: a modul felvétele a csomagokba (T1), jogosultság-alapvonal (A7) | – | T1, T3 | 1,5–2 |
| **M1** | Modulváz (`ft-module-scaffold`): `module.json`, Composer-csomag, szolgáltató, útvonalak, jogosultságok, flagek, navigáció, beállítások (mód, telephely), súgó-váz, `AGENTS.md`, modulhatár-teszt | – | M0 | 1–1,5 |
| **M2** | Anyagjegyzék: táblák, verziózás, érvényesség, körkörösség, helyettesítők (törzsadat), `fulfilment` mező, szerkesztő és lista, `BomDirectory`, `BomChanged`, audit, purger | `manufacturing.boms` | M1; T4, T11 | 3–3,5 |
| **M3** | Gyártási rendelés: táblák, sorszám, állapotgép (`planned`, `released`, `cancelled`), pillanatkép kiadáskor, szükséglet és szabad készlet a rendelésen, lista és részletező, `ProductionOrderDirectory`, `ProductionOrderChanged` | `manufacturing.orders` | M2; T8, T12 | 3 |
| **M4** | Készrejelentés: anyagfogyás és bevételezés egy tranzakcióban, tétel és szavatosság, FEFO, részleges gyártás, selejt, lezárás (teljes és hiánnyal), idempotencia, egyszerű összeszerelés űrlap, `ProductionCompleted`, tételkövetési adatok | `manufacturing.orders` | M0, M3; T3, T7, T9, T15 | 4–4,5 |
| **M5** | Visszavonás (ellentételezés), helyettesítő választása készrejelentéskor, melléktermék (tábla, bevételezés) | `manufacturing.orders` | M4; T17 | 2,5–3 |
| **M6** | Önköltség: árforrás 1. lépcső (katalógusár), munka és rezsi, tervezett költség, pillanatkép a készrejelentésen, `manufacturing.costs.view`, költségnézetek; a 2. lépcső (értékelés) külön PR az A3 után | `manufacturing.costing` | M4 (melléktermék-megosztás: M5); T2, T5, T6, T13 | 2,5–3 (+2 a 2. lépcső) |
| **M7** | Hiánylista (egy- és többszintű), `MaterialRequirements`, beszerzési rendelés piszkozat a Purchasing szerződésén át (A4), `MaterialShortageDetected` | `manufacturing.purchase-suggestions` | M3; A4 (Purchasing, Architekt); teljes tartalom: A5 | 2,5–3 |
| **M8** | Riportok és CSV-export, tételkövetés, `ManufacturingReportSource`; megőrzési szabályok, adatvédelmi források; súgó (az E2E az M12-ben, lásd ott) | a meglévők | M4 (költségriport: M6) | 2,5–3 |
| **M9** | Eladáskori komponens-fogyasztás: `SaleComponentResolver`, `AssemblableQuantity`, POS-bekötés (eladás, visszáru, offline) | `manufacturing.sale-consumption` | M2; A6 (POS ügynök, Architekt); T4 | 3,5–4 |
| **M10** | Valódi gyártás mód bővítése: műveletek és időtartam, minőségellenőrzés (elfogadott, selejt, újramunka) | `manufacturing.routing` | M5; T16 | 4 |
| **M11** | Anyagjegyzék-import (`boms` célpont) | `import.boms` | M2; az import-motor ellenőrzése (19. pont) | 2 |
| **M12** | Pilot-keményítés: negatív készlet szelete, ha a T3 kéri; teljesítménymérés és szükség esetén vetített lekötés; flagek élesítési terve; **E2E fő folyamat (Playwright, DoD F2)**: anyagjegyzék → rendelés → készrejelentés → költség → hiánylista → riport → visszavonás egyben (az M8-ból áthelyezve: Tulajdonosi koordinátori döntés (2026-12-13): az E2E az M12 záró szeletbe kerül) | – | M4–M8, pilot-visszajelzés | 2 |

Összesen kb. 34–39 munkanap; ebben nincs benne az értékelési 2. lépcső (+2 nap) és a QA-körök javítása. Javasolt sorrend és mérföldkövek:

1. **Első használható állapot** (M0–M4, kb. 12,5–14,5 nap): anyagjegyzék, rendelés, készrejelentés, egyszerű összeszerelés; egy gyártó pilot bérlőn bekapcsolható.
2. **Bizonylati teljesség** (M5, M8): visszavonás, riportok, tételkövetés, megőrzés.
3. **Költség és beszerzés** (M6, M7): a T2 döntése és a Purchasing szerződése (A4) szerint.
4. **Modulközi és bővítő szeletek** (M9, M10, M11, M12): a pilot igénye szerinti sorrendben (T17).

Párhuzamosítás: az M0 (Architekt) alatt az M1 előkészíthető, de migráció egyszerre csak egy ágon indulhat a modulban (a gyökér `AGENTS.md` szabálya), ezért az M2–M5 sorban megy; az M7 Purchasing-oldali szerződése (A4) és az M9 POS-oldala más ügynök ágán, párhuzamosan készülhet.

## 21. Hatás a dokumentációra

- A modul létrejöttekor (M1): `modules/Manufacturing/AGENTS.md` (tömör, 3 KiB alatt), a [`module-overview.md`](../../module-overview.md) sora, a [`permissions.md`](../../permissions.md) `## manufacturing` szakasza, a [`data-retention.md`](../../data-retention.md) új szabályai (M8).
- A terv ([`fountaintrade-plan.md`](../../fountaintrade-plan.md)) **nem módosult**. Ha a Tulajdonos a T1 (csomagtábla), T4 (eladáskori fogyasztás pontosítása) vagy T10 (ütemezés) kérdésben dönt, a terv 5., 16. és 24. pontját külön `docs:` commit igazítja.
