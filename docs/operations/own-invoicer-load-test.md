# A saját számlázó egyidejűségi és terheléses mérése (OI20)

Állapot: első mérés, 2026-12-18. **Ez a fejlesztői laptopon (Docker Desktop, 8 látható processzormag, 16 GB) készült, hamis NAV-val és a helyi RustFS tesztobjektumtárral; nem VPS-mérés és nem valódi NAV-mérés.** A számok a kód viselkedését és a szűk keresztmetszetet mutatják, a VPS kapacitását nem. Az 5. pont leírja, hogyan kell a VPS-en megismételni.

A mérőeszköz a `modules/InvoicingOwn/tests/Load/` és a `modules/InvoicingHu/tests/Load/` alatti, `load` csoportú tesztek: normál futtatásban kihagyódnak, csak `FT_LOAD=1`-gyel indulnak. Tervi cél: [`design.md`](../modules/Invoicing/own-invoicer/design.md) 12. pont.

## 1. Mit és hogyan mértünk

| Mérés | Hogyan | Fájl |
|---|---|---|
| Egyidejű kiállítás több bérlőn | N különálló PHP-folyamat (`proc_open`), mindegyik saját adatbázis-kapcsolattal és saját bérlővel, közös indítójellel; mindegyik 15 db 20 soros magyar számlát állít ki a valódi `IssueOwnDocument`-tel és a valódi dompdf-renderelővel, majd befejezi a PDF-et | `OwnInvoicerLoadTest`, `Support/load_issue.php` |
| Egyidejű kiállítás egy bérlőn | ugyanez P folyamattal, mind ugyanazon a bérlőn és számlatömbön | ugyanott |
| Nagy bizonylat | 200 soros számla, egy folyamat, 6 db | ugyanott |
| NAV-sor átereszképessége | a `NavInvoiceReporter` a hamis NAV ellen: költség korlát nélkül, a korláttal (10 kérés/s), egy dolgozó a mért NAV-késleltetésekkel | `NavQueueLoadTest` |
| Kötegelt `manageInvoice` | 100 db 20 soros számla egyetlen kérésben a kliens szintjén | ugyanott |

Minden kiállítási mérés végén a teszt ellenőrzi: bérlőnként hézagmentes, ismétlődésmentes sorszám (1..N), minden bizonylatnak megvan a PDF-je (a függő PDF-eket az ütemezett `ft:invoicing-own:complete-pdf` parancs pótolja), és az `ft:invoicing-own:verify` hibátlan minden mért bérlőre.

A mérés a számlát „hidegen” és „melegen” külön jelenti: a folyamat első bizonylata (osztálybetöltés, gyorsítótár-felmelegedés) a `cold_first_ms`, a többi a `warm` százalékosokba kerül. A „kiállítás” ideje a `IssueOwnDocument::issue()` hívás, benne a PDF renderelése (a renderelés a számot kiosztó tranzakción kívül, a rendszeres szakaszban fut); a „pdf_complete” a fájlsor rögzítése.

## 2. Eredmények: kiállítás (20 soros számla, PDF-fel együtt)

Idők ezredmásodpercben, `warm` (az első bizonylat nélkül), egyetlen futás számonként; a futások közt a laptop terhelése ingadozik, ezért a számok ±20% pontosságú nagyságrendek.

| Forgatókönyv | Folyamat | Bizonylat | Átérés (db/s) | Kiállítás p50 | p95 | Csúcsmemória |
|---|---|---|---|---|---|---|
| több bérlő | 1 | 15 | 1,03 | 879 | 1 198 | 88,5 MB |
| több bérlő | 2 | 30 | 1,83 | 1 044 | 1 169 | 88,5 MB |
| több bérlő | 4 | 60 | 0,88 | 3 541 | 10 235 | 88,5 MB |
| több bérlő | 8 | 120 | 2,03 | 3 424 | 5 586 | 90,5 MB |
| egy bérlő | 1 | 15 | 0,95 | 956 | 1 323 | 88,5 MB |
| egy bérlő | 2 | 30 | 1,70 | 1 117 | 1 199 | 88,5 MB |
| egy bérlő | 4 | 60 | 1,78 | 1 996 | 3 332 | 88,5 MB |
| egy bérlő | 8 | 120 | 2,15 | 3 204 | 5 066 | 88,5 MB |
| 200 soros számla | 1 | 6 | 0,50 | 1 938 | 1 984 | 132,5 MB |

A hideg első bizonylat 1,5–2,4 s (egy folyamat), 3,3–6,8 s (4–8 egyidejű folyamat, a processzor telített).

Amit ebből olvasunk ki:

- **A renderelés adja az időt.** A 20 soros számla kiállításának ~92%-a a dompdf (p50 ≈ 0,8–1,0 s); a sorszámkiosztás, az írás és a PDF-fájlsor rögzítése (`pdf_complete` ≈ 2–4 ms) elhanyagolható. A renderelés processzorigényes, ezért az átérés a magok számával nő (1 → 2 folyamat: 1,0 → 1,8 db/s), majd telítődik (4–8 folyamat: 0,9–2,2 db/s ezen a megosztott laptopon); a 4 folyamatos sor kiugró p95-ét (és a 8 folyamatos sornál kisebb értékét) nem magyarázzuk: a renderelés ideje nőtt, nem a zárakra várakozás (a `render` p95 9,9 s a 10,2 s-ból), tehát a megosztott laptop processzor-ütemezése a valószínű ok. Ezt a VPS-en kell újramérni.
- **Egy bérlő nem lassabb, mint több bérlő.** Az egy bérlős és a több bérlős sorok azonos nagyságrendűek (2 folyamat: 1,70 vs 1,83 db/s; 8 folyamat: 2,15 vs 2,03 db/s). A számlatömb zárja csak a rövid írási szakaszt tartja, a renderelés a záron kívül van; ez igazolja a terv 12. pontját, miszerint egy bérlő sorosítása nem a renderelést sorosítja.
- **Memória:** 20 sorosnál 88,5 MB, 200 sorosnál 132,5 MB csúcs, korlátos.

### Összevetés a terv 12. pontjának céljaival

| Cél | Mért | Megfelel? |
|---|---|---|
| kiállítás p95 < 1,5 s, 20 soros, PDF-fel | 1 folyamatnál p95 1,2–1,3 s (p50 0,9–1,0 s); 2 folyamatnál p95 1,2 s; 4–8 egyidejű folyamatnál p95 3,3–10 s | **igen, ha a kiállítások nem torlódnak egymásra a processzoron;** terhelés alatt (több egyidejű renderelés, mint mag) nem. A mérés laptopon készült; a VPS-mérés a döntő (5. pont) |
| 200 soros számla < 5 s, korlátos memória | p50 1,9 s, p95 2,0 s (egy folyamat); 132,5 MB | igen |
| nincs közös zár bérlők között; egy bérlő sorosít | a több bérlős és az egy bérlős átérés azonos nagyságrendű | igen |
| hézagmentes sorszám, hiba nélkül ellenőrizhető | minden futásban 1..N, `ft:invoicing-own:verify` hibátlan minden mért bérlőre | igen |

## 3. A mérés által talált hiba és a javítás

**Holtpont a PDF fájlsor rögzítésénél (javítva, InvoicingOwn 2.10.1).** Négy vagy több egyidejű folyamatnál a mérés `Deadlock found when trying to get lock` hibával állt le, illetve bizonylatok PDF nélkül maradtak. Az `InnoDB` holtpont-napló szerint két `OwnDocumentPdf::complete()` tranzakció egymás résének (`gap`) zárára várt az `invoicing_own_document_files_document_id_unique` indexen: a `OwnDocumentFile::where('document_id', …)->lockForUpdate()->exists()` ellenőrzés a még nem létező sorra rést zárol, két tranzakció pedig ugyanabba a résbe próbált beszúrni. A zár fölösleges volt: a tranzakció előbb a bizonylat sorát zárolja (`lockForUpdate`), ami egy bizonylatra már sorosít, és az egyedi index védi a duplikációt. A javítás: a létezés-ellenőrzés zár nélkül fut. Az `attempt()` a hibát lenyelte (csak naplózta), ezért a bizonylat PDF nélkül maradt, amíg az ütemezett `ft:invoicing-own:complete-pdf` parancs be nem fejezte; a javítás után a 4 és 8 folyamatos sorokban `pdf_completion_failures` = 0.

A hiba a már összefésült kódban volt. Éles bérlőn csak két egyidejű PDF-befejezésnél jelentkezhetett ugyanannál a bérlőnél; hatása a PDF késése volt, a számla és a sorszám sértetlen maradt (a mérés ezt is ellenőrizte). A holtpont deterministikus egységteszttel nem reprodukálható (két egyidejű adatbázis-kapcsolat kell hozzá); a regressziót a 4 és 8 folyamatos terheléses sor fogja meg.

## 4. Eredmények: a NAV-sor

Hamis NAV, egy folyamat, 60 számla; a `NavInvoiceReporter` egy számlát tokenExchange + manageInvoice + queryTransactionStatus hívással visz végig.

| Mérés | Eredmény |
|---|---|
| a bejelentő költsége korlát nélkül (`requests_per_second` = 0) | p50 ≈ 44 ms / számla (p95 56 ms, a hideg első 456 ms) → ≈ 19,5 számla/s egy folyamaton |
| a 10 kérés/s korláttal | 9,31 számla/s; 68 `THROTTLED` újrapróbálás (a korlát tartja a plafont: ≤ 11 számla/s elfogadva) |
| egy dolgozó a mért NAV-késleltetésekkel (tokenExchange 350 ms, manageInvoice 300 ms, queryTransactionStatus 300 ms) | ≈ 1,0 számla/s dolgozónként → W dolgozóval ≈ min(W × 1,0; ~10) számla/s |
| kötegelt `manageInvoice`: 100 db 20 soros számla egy kérésben | XML-építés 51–75 ms, kliens-hívás 71–88 ms (hamis NAV), kérés 2 374 630 bájt (≈ 2,3 MiB), `NavClient::timeoutFor` = 19 s; a 100 tétel mindegyikéhez eredmény jött vissza |

### A kötegelésről szóló döntés: nem indokolt a mérés alapján

A terv a kötegelést (≤ 100 számla kérésenként) akkor írta elő, ha a forgalom a NAV platformkorláthoz közelít. A mérés alapján most nem:

- A beállított korlát művelettípusonként 10 kérés/s (`invoicing-hu.nav.requests_per_second`), és a bejelentő a korlát alatt is 9,3 számla/s-et visz át; a terv szövege szerint a platformkorlát ennél szigorúbb is lehet (kb. 1 `manageInvoice`/s az egész platformra). **A valódi korlátot nem mértük (M10).**
- A várható terhelés a legrosszabb esetben (500 bérlő × 500 számla/hó, a Prémium kerete) ≈ 250 000 számla/hó ≈ 8 300 számla/nap ≈ 0,1 számla/s átlagban, csúcsban 1–2 számla/s. Még az 1 számla/s-os, legszigorúbb olvasat is naponta ≈ 86 000 számlát enged át.
- A kötegelés a `TaxReportProcessor`, a `NavInvoiceReporter` és az állapotgép egy-dokumentumos szerkezetét érintené (tételenkénti eredmény visszavezetése a bizonylathoz, egy tétel hibája ne akadályozza a többit); ez nagy kockázat, amit a mérés nem indokol.
- A kliens (`NavClient::manageInvoice`) és a hamis NAV már most is többtételes kérést kezel (`index` tételenként), tehát a kötegelés később a kliens módosítása nélkül építhető rá.

Újranyitás feltételei (a runbook `docs/operations/own-invoicer-runbook.md` figyelőszámai mellé): a NAV-hívások tartósan a korlát 30%-a fölött, vagy a legrégebbi függő beküldés életkorának p95-e 5 percnél több; vagy a valódi korlát (M10) 1/s alatt van, és a forgalom ezt megközelíti. A kötegelés tervi javaslata: a köteg méretét a kérés bájtmérete is korlátozza (≤ 5 MiB), mert a `timeoutFor` (15 s + 2 s/MiB, legfeljebb 60 s) a mért 2,3 s/MiB válaszidő mellett a 10 MiB fölötti kérésekre szűk.

### Időkorlát a köteg méreténél

Az 5000 soros számla időkorlát-javítása (`NavClient::timeoutFor`: 15 s alap, +2 s minden teljes MiB-ra, legfeljebb 60 s) már az OI18-ban elkészült. Az OI20 két új esetet rögzít a `NavRequestTimeoutTest`-ben: egy 100 számlás köteg 20 soros számlákkal (≈ 2,3 MiB, 19 s) és 100 soros számlákkal (≈ 10 MiB, 33 s), továbbá egy tesztet, amely 5 MiB-ig, 256 KiB-os lépésekkel igazolja, hogy az időkorlát a mért 11,5 s / 5 000 000 bájt válaszidő 1,75-szörösét megtartja.

## 5. Megismétlés a VPS-en

Előfeltétel: a tesztkörnyezet (MariaDB, RustFS vagy az éles S3-tól elkülönített objektumtár, Redis) a `compose.yaml` szerint. A mérés a **tesztadatbázison** fut (`DatabaseTruncation`), ne az éles adatbázison.

```sh
docker compose run --rm -e FT_LOAD=1 -e INVOICING_HU_PROFILE_ENABLED=true \
  -e FT_LOAD_TENANTS=6 -e FT_LOAD_COUNT=20 -e FT_LOAD_LINES=20 \
  test php artisan test --compact --filter=many_tenants modules/InvoicingOwn/tests/Load

docker compose run --rm -e FT_LOAD=1 -e INVOICING_HU_PROFILE_ENABLED=true \
  -e FT_LOAD_PROCESSES=4 -e FT_LOAD_COUNT=20 \
  test php artisan test --compact --filter=one_tenant modules/InvoicingOwn/tests/Load

docker compose run --rm -e FT_LOAD=1 -e INVOICING_HU_PROFILE_ENABLED=true \
  -e FT_LOAD_LARGE_LINES=200 \
  test php artisan test --compact --filter=large_document modules/InvoicingOwn/tests/Load

docker compose run --rm -e FT_LOAD=1 test php artisan test --compact modules/InvoicingHu/tests/Load
```

- A mérés eredménye a futás kimenetén (`STDERR`) a `LOAD {…}` sorokban van (JSON); a `FT_LOAD_REPORT` környezeti változóval fájlba is írható (az útvonalnak a futtató konténerben kell létezni).
- A `FT_LOAD_TENANTS` (több bérlő, alapérték 6), `FT_LOAD_PROCESSES` (egy bérlő, alapérték 4), `FT_LOAD_COUNT` (számla folyamatonként, alapérték 20), `FT_LOAD_LINES` (sor számlánként, alapérték 20), `FT_LOAD_LARGE_LINES` (alapérték 200) szabályozza a terhelést.
- A munkavégző folyamatok `INVOICING_HU_PROFILE_ENABLED=true`-val kapják a valódi magyar profilt; enélkül a kiállítás `invalid_invoice_state` miatt elutasít.
- Egyszerre csak egy futás mehet (egy közös tesztadatbázis). A mérés alatt a VPS-en ne fusson más terhelés.
- A VPS-en a céloknak a 2. pont táblázata szerint kell megfelelni: p95 < 1,5 s a 20 soros számlára a várt egyidejűségnél, 200 sor < 5 s; ha a p95 a magok számánál több egyidejű kiállításnál romlik, a renderelés processzorigénye a szűk keresztmetszet (a `design.md` 12. pontja szerinti sorosítás nem).

## 6. Ami nincs megmérve

- Valódi VPS (processzor, tárolás, hálózat); a laptop-eredmények nem vihetők át.
- A valódi NAV platformkorlát és -késleltetés terhelés alatt (M10); a hamis NAV késleltetése a korábbi, egy számlás mérésekből (M2, M15) származik.
- Egyidejű PDF-megnyitás, e-mail-küldés és a böngészős felület terhelése.
- Az 500 bérlős teljes rendszerterhelés a saját számlázóval együtt (lásd [`docs/load-test.md`](../load-test.md), amely a számlázót nem érinti).
