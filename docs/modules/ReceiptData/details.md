# ReceiptData modul – részletek

A modul `AGENTS.md`-jéből kiszervezett leírás (lásd [`docs/module-docs.md`](../../module-docs.md)). A rövid, kötelező rész: [`modules/ReceiptData/AGENTS.md`](../../../modules/ReceiptData/AGENTS.md); a napló: [`handoff-log.md`](handoff-log.md).

## Nettó / ÁFA / bruttó bontás (napi előnézet)

- A `BuildReceiptDataPreview` kategóriánként (NAV-kategória × ÁFA-azonosító × a megfeleltetés érvényessége) külön összegzi az eladások (`sale_*`), a módosító bizonylatok (`modifying_*`, visszáru és sztornó, negatív előjellel) és az összes (`total_*`) nettó / ÁFA / bruttó értékét (`*_net_minor`, `*_vat_minor`, `*_gross_minor`), valamint a nap összesített `totalNetMinor` / `totalVatMinor` / `totalGrossMinor` értékét. Minden összeg minor unit (HUF-nál egész forint), egész szám (`VatAmounts`), lebegőpontos érték nincs.
- A bucketet a forrás dönti el (eladás vagy visszáru), nem az összeg előjele.
- A hiányzó NAV-megfeleltetésű kategória is megjelenik az összegeivel (a kategórianév üres), és a `nav_vat_category_mapping` blokkoló jelzi; kivétel nincs.
- Ellenőrzés (`amount_inconsistency` blokkoló): egy tételnél `net + vat ≠ gross`, vagy egy bizonylat tételeinek összege eltér a bizonylat tárolt nettó / ÁFA / bruttó végösszegétől.
- Az összegek szerveroldalon, `Money::format`-tal, az aktív nyelven formázottak (`*_formatted`).

## Döntések

### Kerekítési szabály (2026-12-05)

Az előnézet semmit nem kerekít és nem számol újra. A kategória-összeg a POS által a bizonylatra kiírt, tételenként már kerekített (`VatCalculator::fromNet`, fél felfelé, 0 tizedes) értékek egész számú összege.

- Indok: a vevő kezében lévő nyugta az irányadó bizonylat, a NAV-nak ugyanazt a számot kell látnia. A kategória-nettóból utólag újraszámolt ÁFA eltérhet a kiállított nyugtáktól: 3 × 101 Ft 27%-on tételenként 27, összesen 81; a 303 Ft-ból újraszámolva 82.
- Mivel tételenként `gross = net + vat`, a bruttó tétel, bizonylat, kategória és nap szinten pontosan egyezik.
- Részvisszárunál a POS az utolsó darabnál a maradékot adja, ezért a darabokban visszavett tétel kategória-összege minden komponensben pontosan kinullázódik (teszt: `ReceiptDataVatBreakdownTest`).
- A döntés a „kiállított bizonylat adata a mérvadó, utólagos módosítás csak módosító bizonylattal” elvet követi. A NAV elvárt kerekítési módját a nyilvános specifikációval 2026-12-05-én ellenőriztük: a nyugta-adatszolgáltatás csak kategóriánkénti bruttót kér, kerekítési szabályt nem ír elő, ezért a döntés ellentmondásba nem ütközik (részletek: „NAV kerekítési szabály – igazolás”).

### Szerződésváltozás (`ReceiptDataPreview`, 2026-12-05)

Modulon belüli, additív: új `totalNetMinor`, `totalVatMinor` mező; a `vatCategories` sorai új `sale_*`, `modifying_*`, `total_*` `_net_minor` / `_vat_minor` kulcsokat kaptak (a meglévők változatlanok); új blokkoló: `amount_inconsistency`. Más modul nem használja.

## NAV kerekítési szabály – igazolás

Állapot: 2026-12-05. A vizsgálat csak nyilvános forrásokból készült; NAV-API hívás nem történt.

### Ellenőrzött források

- NAV Nyugta-adatszolgáltatás interfészleírás **v1.3** (2026-08-31; a tárban v1.0, v1.2 és v1.3 van, ez a legfrissebb): [`NAV_Nyugta_adatszolgaltatas_IF_specifikacio_v1.3.pdf`](https://github.com/nav-gov-hu/eRECEIPT/blob/master/docs/specification/NAV_Nyugta_adatszolgaltatas_IF_specifikacio_v1.3.pdf) (nav-gov-hu/eRECEIPT), a `/receipt/create`, `/receipt/modify`, `/receipt/detail` és a hibakódok.
- A sémák: [`receipt-if-schema-v1.1.1.xsd`](https://github.com/nav-gov-hu/eRECEIPT/blob/master/xsd/1.1/receipt_datareport/receipt-if-schema-v1.1.1.xsd) és `v1.1.xsd` (`http://schemas.nav.gov.hu/NTCA/1.0/receipt`). Hogy a v1.3 leírás melyik sémaverzióra hivatkozik, a leírás nem mondja ki; a `FixedDecimal112Type`, `FixedDecimal212Type`, `PositiveFixedDecimal112Type` és `ForintValueType` a leírás facet-tábláival egyezik.
- NAV, [Nyugtaadat-szolgáltatás – kérdések és válaszok](https://nav.gov.hu/ado/enyugta/kerdesek-es-valaszok/nyugtaadat-szolgaltatas) (hivatalos GYIK, 1. és 2. oldal).
- A tár `README.md`-je és a #74, #89 vita (letöltött oldalszöveg): kerekítésről nem szól.
- Másodlagos, **nem hivatalos** (csak tájékoztatásul): hvg.hu, 2008-02-27 (az 1 és 2 forintos érmék kivonása utáni 5 forintos készpénz-kerekítés); Billzone.eu wiki.

A `nem igazolt` jelölés azt jelenti: a fenti forrásokban nincs rá állítás, és más forrásból sem lett igazolva.

### Eredmény a kérdésenként

| Kérdés | Igazolt állítás | Forrás |
|---|---|---|
| (a) ÁFA-összesítő sorok | **Nincs `vatRateSummary`-szerű nettó / ÁFA összesítő.** A beküldött `vatCategoryItems/vatCategory` sora csak `vat` (kategórianév), `saleDocument` és `modifyingDocument` mezőt tartalmaz; mindkét összeg **bruttó** (a séma szerint: „bruttó összeérték adott ÁFA csoporthoz”). Nettó és ÁFA-összeg sem a kérésben, sem a `/receipt/detail` válaszban nincs. | Leírás 2.1.3.1 (7. pont), 2.1.4.2; XSD `ReceiptVatCategoryRowType` |
| (a) összesítés módja | A nap nyugtáinak adót is tartalmazó ellenértékét (bruttó összeg) az alkalmazott adómérték szerint **összesíteni** kell; az értékesítési és a módosító / érvénytelenítő nyugtákat külön, összeg és darabszám szerint; a módosítót a végösszege **előjele szerint**, az adott adómértékhez számítva. A `total` az összes ÁFA-kategória bruttó összegének „szummája”. | NAV GYIK; leírás 2.1.3.1 (7–8. pont) |
| (a) tételenkénti vagy összesítőből számolt | **Nem igazolt**, hogy a NAV mit vár tételenkénti kerekítésről: ilyen szabály nincs, mert a tételszintű összeg, nettó és ÁFA nem része az adatszolgáltatásnak. | (hiány) |
| (b) tűrés a `nettó + ÁFA = bruttó` összefüggésre | **Nem alkalmazható és nem igazolt:** nettó és ÁFA mező nincs, így tűrést sem ad meg a dokumentáció. A sémában nincs `xs:assert`; a leírásban nincs a `total` és a kategóriák összege közti tűrés, és az sem, hogy a NAV ezt ellenőrzi-e (az általános `EPGP9001` „tartalmi összefüggések” hiba mögötti szabályok nincsenek felsorolva). | XSD (0 `xs:assert`); leírás 3.2 |
| (c) HUF kerekítés, 5 forintos készpénz-kerekítés | **Nem igazolt.** A leírás, a séma, a GYIK és a tár vitái nem tartalmazzák a „kerek” szótövet sem. Az összegmezők formátuma pénznemtől függetlenül legfeljebb kétjegyű fix tizedes; az átszámított forintérték (`totalAmountInForint`) 0 tizedesjegyű. A készpénz-kerekítés ÁFA-alapra gyakorolt hatása csak másodlagos forrásban (hvg.hu 2008; Billzone) szerepel („a kerekítési különbözet nem ÁFA-alap”), hatályos jogszabályi szöveggel nem lett igazolva. | XSD `FixedDecimal112Type`, `ForintValueType`; másodlagos források |
| (d) számformátum | `saleDocument`: `PositiveFixedDecimal112Type`, tehát **≥ 0**, legfeljebb 2 tizedes, ±999 999 999,99; `modifyingDocument`: `FixedDecimal112Type`, előjeles, legfeljebb 2 tizedes, ±999 999 999,99; `total`: `FixedDecimal212Type`, előjeles, legfeljebb 2 tizedes, ±9 999 999 999 999 999 999,99; `exchangeRate`: 1–1000, legfeljebb 4 tizedes (forintnál `nil` vagy `1`); darabszámok: 0–9 999 999, a két darabszám közül legalább az egyik nem 0. A leírás példái egész számot (`1000`) és `0.00` / `120000.00` alakot is használnak, tizedespont a tagoló. Egy ÁFA-kategória egyszer szerepelhet (`EPGP0020`). | Leírás 2.1.3.1 és 5.2, 5.5 példák; XSD |

### Összevetés a megvalósítással

- **ReceiptData (`BuildReceiptDataPreview`, `VatAmounts`)**: a kategória bruttója a POS által a bizonylatra kiírt tételenkénti bruttó egész számú összege, újrakerekítés nélkül. Ez a NAV GYIK „bruttó összeg adómérték szerinti összesítése” és a `total` = kategóriák összege követelményét **kielégíti**; a `totalGrossMinor` definíció szerint a kategóriák (eladás + módosító) összege. A módosító bizonylat előjeles összege a `modifyingDocument`-be kerül (a visszárut az előnézet negatív előjellel veszi), az eladás a `saleDocument`-be, a forrás szerint; a GYIK „végösszeg előjele szerint” szövegével ez egyezik (az előnézet jelenleg csak a `ReturnDirectory` visszáruit kezeli módosító bizonylatként, ezek mind csökkentők; növelő módosító bizonylat nincs, így az előjel-szabály eltérő esetet nem hoz).
- **A nettó és az ÁFA az előnézeten belső ellenőrző adat**, a NAV-nak nem kerül beküldésre; a #82 kerekítési döntése (nincs újraszámolás a kategória-nettóból) ezért a NAV felé **nem hordoz kerekítési kockázatot**, és a NAV-tól eltérő eredményt sem okozhat. Az `amount_inconsistency` blokkoló szigorúbb, mint bármely NAV-elvárás (pontos egyezés, tűrés nélkül); ez szándékos belső védelem.
- **POS (`Checkout`, `ProcessReturn`, `VatCalculatorService::fromNet`)**: tételenként a nettóból számolt ÁFA, fél felfelé, 0 tizedesre (`BigRational`, pontos osztás, majd `toScale(0, HalfUp)`); `gross = net + vat`. A POS az eladás bizonylatára 5 forintos készpénz-kerekítést nem alkalmaz (a kódban `Cash5` az eladási és visszáru útvonalon nincs használva), így a beküldendő bruttó a bizonylat bruttó végösszege. Hogy a törvény szerinti ÁFA-kerekítés tételenként, bizonylatonként vagy összesítve történik-e, az Áfa tv. szövegéből **nem lett igazolva** (a szöveg nem lett lekérve); ez a POS-ÁFA helyességét érinti, a NAV adatszolgáltatást nem.
- **`VatCalculatorService::summarize` (`Aggregate` stratégia)** a ReceiptData-ban nincs használatban; a NAV semmilyen követelménye nem indokolja.

### Következtetés

**Egyezik, eltérés nem található.** A NAV nyugta-adatszolgáltatás kategóriánként csak bruttó összeget vár, az összeg a kiállított bizonylatok összesítése, kerekítési vagy egyezési szabályt (tűrést) a nyilvános dokumentáció nem ad. A #82 megvalósítása ezt teljesíti; kódmódosításra nincs spec-igazolt ok, ezért kód nem változott.

**Nem igazolt (nyitva):**

- az 5 forintos készpénz-kerekítés kezelése az adatszolgáltatásban (bruttó = a bizonylat tárgyi értéke vagy a ténylegesen fizetett, kerekített összeg), és hogy a NAV ezt akár a tesztben, akár élesben ellenőrzi-e;
- hogy a NAV a `total` és a kategóriák összegét, valamint a darabszámokat a feldolgozásnál ellenőrzi-e, és mekkora tűréssel (a sandboxban kell kipróbálni, jelen munkában NAV-hívás nem történt);
- az Áfa tv. ÁFA-kerekítési szabálya (tételenkénti, bizonylatonkénti vagy összesített számítás);
- hogy a v1.3 leírás a `v1.1.1` sémát használja-e (a v1.2 leírás a v1.1 sémára hivatkozik).

### A beküldő építésekor figyelembe veendő (a leírásból igazolt kötések)

- Az összeget a minor unit egész számából kell képezni (HUF-nál `N` vagy `N.00`), lebegőpontos érték nélkül; a `saleDocument` nem lehet negatív, tehát egy kategória eladás-összege negatív esetén blokkolni kell, nem előjelet cserélni.
- Egy NAV-kategória egyszer szerepelhet (`EPGP0020`): a belső kategóriasorok kulcsa (ÁFA-azonosító × NAV-kategória × megfeleltetés érvényessége) finomabb, ezért a beküldés előtt a NAV-kategórianév szerint össze kell vonni az azonos nevű sorokat (az előnézeten a belső bontás marad).
- Egy adatszolgáltatás egy pénznemre, egy tárgynapra és egy sorszámtartományra (nyugtatömbre) szól; a napi összesítés ezért sorszámtartományonként külön kerül beküldésre (a `receipt_serial_mapping` blokkoló ezt takarja).

## Beküldés a NAV sandboxba (2026-12-06)

Feature flag: `receipt-data.enyugta-submission` (bérlőnként, alapból ki; a `receipt-data.enyugta` mellett kell). Éles NAV-hívás nincs: a `NavReceiptEndpoint` minden kimenő NAV-hívás előtt ellenőrzi az URL-t, és csak `https://bv-receipt-if.enyugta.nav.gov.hu` (a sandbox, port, felhasználó, query nélkül) fogadható el; minden más (az éles host is) `NavEndpointNotAllowed`, kérés nélkül. A hitelesítés (`/auth/token`), a referenciaadatok és az új hívások (`/receipt/create`, `/receipt/list`) ugyanazon az őrön mennek át. Az engedélyezett host a kódban van (`ALLOWED_HOSTS`), nem a konfigurációban, hogy a konfiguráció átírása ne nyissa meg az élest.

### Adatfolyam és szerződés

- `Contracts\ReceiptDataSubmissions` (`submit`, `retry`, `find`, `recent`), `ReceiptSubmissionData`, `ReceiptSubmissionStatus`, `ReceiptSubmissionBlocked`. Az implementáció a `ReceiptSubmissionService`.
- A `BuildReceiptDataReport` a napi előnézetből adatszolgáltatást (`ReceiptDataReport`) készít: a kategóriasorokat NAV-kategórianév szerint összevonja (`EPGP0020`), a bruttó összeget a minor unit egész számából `N.00` alakban írja, a `saleDocument` nem lehet negatív, a kategóriaösszeg legfeljebb ±999 999 999, a darabszám legfeljebb 9 999 999, a `total` a kategóriák pontos összege. A kezdő sorszám (`serialNumber`) a nap összes bizonylatának (eladás és módosító) legkisebb `FT-nnnnnn` sorszáma; egy tárgynap egy adatszolgáltatás (egy sorszámtartomány). Hiányzó vagy nem egységes sorszám: `receipt_serial_mapping` / `modifying_document_serials` blokkoló az előnézeten is (a korábbi, mindig jelzett `issuing_software_registration` megszűnt, a regisztrációt a NAV `EPGP0002` hibája jelzi; az előnézet `receipt_serial_mapping` jelzése csak hiányzó vagy használhatatlan sorszámnál marad).
- Csak lezárt nap (budapesti idő szerint a mai nap előtti) küldhető: `day_not_closed`, `future_date`, `nothing_to_report` blokkoló; az `--open-day` kapcsoló csak a kézi sandbox-próbánál van (a mai nap adata még változhat).
- Tárolás: `receipt_data_submissions` (bővítő migráció, új tábla, backfill nincs), `BelongsToTenant`, egyedi `(tenant_id, applicable_date)`. A sor a kész adatszolgáltatást (`payload`: kategóriák, összeg, darabszámok, sorszám; hitelesítő adat, token nem), a tartalom SHA-256 hash-ét, az állapotot, a kísérletek számát, a NAV-azonosítót és csak egy rövid, szűrt hibakódot tárol (NAV-válasz törzs soha).

### Állapotok és idempotencia

- Állapot: `queued` → `submitting` → `submitted` (végleges), `retry_scheduled`, `rejected` (a NAV elutasította, adatjavítás után kézi újrapróbálás), `failed` (kísérlet-korlát vagy hiányzó hitelesítő; kézi újrapróbálás), `conflict` (a NAV-nál ugyanerre a napra és sorszámra eltérő adat van; kézi egyeztetés).
- Az `--open-day` engedély a sorban (`allow_open_day`) is tárolódik: a kézi újrapróbálás megőrzi, ezért az `--open-day`-jel készült sor nem akad `day_not_closed`-on; engedély nélkül készült sor újrapróbálása nem kap engedélyt.
- Ugyanarra a napra újra `submit`: azonos adattartalomnál nincs új sor és nincs új NAV-hívás (visszaadja a meglévőt); megváltozott adatnál a még el nem fogadott sor tartalma frissül; **elfogadott napnál megváltozott adat blokkol** (`already_submitted_with_different_data`): beküldött adatszolgáltatás módosítása (`/receipt/modify`) nincs megvalósítva.
- A beküldés sorfeladat (`SubmitReceiptData`, `TenantAware`); egyetlen, atomi `UPDATE`-es foglalás (`claim`) engedi a kísérletet, ezért a duplán ütemezett vagy elveszett sorfeladat nem küld kétszer. A foglalás 300 másodperces bérlet (`ReceiptSubmissionRunner::LEASE_SECONDS`): a legrosszabb egy kísérlet minden hívása 15 s időkorlátos: egyeztetés = hitelesítés 15 s + 5 listaoldal × 15 s = 90 s, majd a `create` = hitelesítés 15 s + `create` 15 s = 30 s, összesen legfeljebb 120 s; a bérlet ennek két és félszerese, és a lejárt bérletű `submitting` sor újra felvehető anélkül, hogy egy még futó kísérletet kettőzne.
- Újrapróbálás: legfeljebb 6 kísérlet, várakozás 1, 5, 15, 60, 120 perc; a sorfeladat késleltetett új sorfeladatot ad fel, és az `ft:receipt-data:process-due` parancs (5 percenként ütemezve, csak bekapcsolt flagű bérlőnél) újraadja az esedékes vagy elveszett munkát.
- Kimenet-osztályozás (`NavReceiptClient`; csak a kapcsolati és HTTP-kliens kivételek, `ConnectionException` → `connection`, a többi `HttpClientException` → `request_failed`, számítanak ismeretlen kimenetelnek; a programhiba nem nyelődik le, továbbmegy a futtatóhoz, ami `internal_error`-ként ütemez újra egyeztetéssel): `SUCCESS` + érvényes azonosító = elfogadva; `EPGP0002/0013/0017/0020/0046/9001` és más, nem ideiglenes hibakód vagy 4xx = elutasítva; `EPGP9000`, 429, hitelesítési hiba = ideiglenes (nem dolgozta fel a NAV); időtúllépés, kapcsolati hiba, 5xx, `EPGP0010`, értelmezhetetlen válasz = **ismeretlen kimenetel**.
- **Ismeretlen kimenetel után a következő kísérlet előtt egyeztetés**: `/receipt/list` az adott napra; ha a NAV-nál megtalálható azonos dátumú, sorszámú, darabszámú és összegű `RECORDED` adatszolgáltatás (a `totalAmount` szigorú, lebegőpont nélküli elemzéssel `N`, `N.0` vagy `N.00` alakú egész összeg; minden más alak, pl. tört, kitevő, ezres tagolás, nem egyezik, ezért `conflict`), a sor `submitted` lesz a NAV azonosítójával, új `create` nélkül; ha a lista üres, újra küld; ha a lista nem érhető el, nem küld, hanem újra ütemez; ha ugyanarra a napra és sorszámra eltérő adat van, `conflict`. A kérésazonosító (`requestId`) kísérletenként új UUID.
- Bérlő-elkülönítés: a modell `BelongsToTenant`, a sorfeladat a bérlő környezetében fut, a hitelesítő adat a bérlő saját NAV beállításából jön; más bérlő sorát se lekérdezni, se újrapróbálni, se futtatni nem lehet (teszt).

### Döntések a nyitott pontokra (2026-12-06)

1. **5 forintos készpénz-kerekítés.** Az adatszolgáltatás a bizonylatra kiírt bruttó tárgyi értéket (`gross_total`) összesíti, soha nem a ténylegesen fizetett, kerekített összeget (`paid_total`). Indok: a POS az eladás bizonylatára nem alkalmaz készpénz-kerekítést (a kerekítési különbözet nem része a bizonylat értékének), a NAV kategóriánként a bizonylatolt értékesítés bruttó összértékét kéri, és a másodlagos források szerint a kerekítési különbözet nem ÁFA-alap. A hatályos jogszabályi szöveggel **nem igazolt**, és a sandbox sem dönti el (a próbán a bizonylat bruttója elfogadott, a kerekített fizetésre nincs ellenpróba; **könyvelői kérdés**); ha a könyvelőtől vagy a NAV-tól más szabály derül ki, ez az egyetlen hely (`BuildReceiptDataReport`) változik. Teszt: `ReceiptSubmissionTest::test_the_report_uses_the_issued_document_gross_and_never_the_cash_rounded_payment` (készpénzes eladás 1274 Ft bruttóval, 1275 nem jelenik meg).
2. **A `total` ellenőrzés tűrése: 0.** A `total` a kategóriák (eladás + módosító) bruttójának pontos, egész számú összege; a beküldés előtt a builder egyezést ellenőriz, eltérésnél `total_mismatch` blokkol, nem küld. A sandbox-próbán igazolódott: a `total`-tól ±1 eltérés `EPGP9001` elutasítás, a nulla tűrés tehát a NAV szabálya is (lásd „Sandbox-próba eredménye”).
3. **Áfa tv. szerinti kerekítés.** A beküldés nem számol ÁFÁ-t és nem kerekít újra: csak a POS által kiállított bizonylatok tételenként (fél felfelé, 0 tizedes) kerekített bruttó összegét összegzi (lásd „Kerekítési szabály (2026-12-05)”); a NAV nettót és ÁFA-t nem kap. Így a törvény szerinti kerekítési mód (tétel, bizonylat vagy összesített szint) kizárólag a POS számítását érinti, nem a beküldést; ez továbbra is a POS/Core oldal nyitott, jogilag igazolandó pontja, a beküldő nem rögzíti és nem is kerüli meg.

### Kézi sandbox-próba (a felhasználó adja a hozzáférést, a repóba nem kerül titok)

Előfeltétel: a bérlő magyar; a NAV technikai felhasználó mentve van (NAV Incoming űrlap); a `receipt-data.enyugta` és a `receipt-data.enyugta-submission` flag a bérlőre be van kapcsolva (`ft:flag:enable ...`); a NAV ÁFA-megfeleltetés mentve; a szoftver regisztrálva a sandboxban (`docs/pilot-install-checklist.md` 5.1); a napnak van POS-forgalma és sorszámozott bizonylata.

1. Szárazon (semmi nem tárolódik, NAV-hívás nincs): `docker compose exec -T app php artisan ft:receipt-data:submit <tenant-id> <YYYY-MM-DD> --dry-run`. Kiírja az adatszolgáltatást (kategóriák, összeg, darabszámok, kezdő sorszám) vagy a blokkolók listáját.
2. Beküldés a sandboxba: ugyanez `--dry-run` nélkül (a mai napra `--open-day`). A parancs először kiírja a végpontot (csak a sandbox fogadható el), tárolja és beküldi az adatszolgáltatást, és az állapotot írja ki (`submitted` + NAV azonosító, `retry_scheduled`, `rejected` + kód). A felületen ugyanez a Napi összesítő alatt (Beküldés szakasz) érhető el.
3. Mit kell megfigyelni és rögzíteni a naplóban: elfogadja-e a NAV a `N.00` összegeket; a `total` és a darabszám ellenőrzése (próba: szándékosan eltérő érték csak a NAV tesztben, soha éles adattal); elfogadja-e a `FT-000001` sorszámformátumot; mit ad a `/receipt/list` ugyanarra a napra (az egyeztetés ezt használja); a kerekítésre vonatkozó bármely hibaüzenet. Hibakód a felületen és a parancs kimenetén szűrt rövid kóddal jelenik meg; részletek a NAV oldalán a `requestId`-val (a sor `last_request_id` oszlopa) kereshetők.
4. Újrapróbálás: elutasított vagy sikertelen sor a felületen az „Újrapróbálás” gombbal vagy `ft:receipt-data:process-due` az esedékes munkára; elfogadott napot a rendszer nem küld újra.

### Sandbox-próba eredménye (2026-12-06/07)

Valódi hívások a NAV sandboxba a `main` `656769a` kódjával (a felhasználó adta a hozzáférést; titok a tárba nem került, a próbák csak a sandboxot érték).

- **Hitelesítés és referenciaadat:** az `auth/token` sikeres. A referenciaadat ÁFA-kategóriái: `0%`, `5%`, `18%`, `27%`, `Alanyi adómentes`, `Egyéb`. A regisztrált szoftver neve: `Vendolum`.
- **Beküldés és egyeztetés:** a `receipt/create` elfogadta az adatszolgáltatást; az azonosító alakja `<adószám 8>_<YYYYMMDD>_<n>`. A `receipt/list` ugyanazt a napot megtalálja, tehát az ismeretlen kimenetel utáni egyeztetés működik.
- **`total` tűrése: 0.** Az összegtől ±1 eltérés `EPGP9001` elutasítás, ezért a nulla tűrés (pontos összeg) helyes marad. A `total` = eladás + módosító összeg; a módosító összeg negatív is lehet (elfogadott), az eladás − módosító összegzés elutasított.
- **Nullás kategóriasor** (pl. `Alanyi adómentes` 0.00 / 0.00) elfogadott; a kód a nullás sort változatlanul beküldi, nem hagyja el.
- **Sorszámformátum:** az `FT-000001` és az `A/2026/000001` is elfogadott, tehát a POS sorszámformátuma nem korlátoz.
- **Ismeretlen ÁFA-kategórianév** (`99%`): `EPGP0017` elutasítás (a kategória csak a referenciaadat nevei közül választható).
- **`requestId`:** a `receipt/create`-nél kötelezően UUID formátumú (nem UUID: `EPGP9001`); a futtató `Str::uuid()`-ot használ, ez megfelel (a teszt-azonosítók, pl. `req-1`, csak `Http::fake`-ben élnek).
- **Nem igazolható a sandboxban** (ezek nyitott pontok maradnak):
  - az 5 forintos készpénz-kerekítés hatása: a kód a bizonylat bruttóját küldi, nem a kerekített fizetést; a NAV mindkettőt elfogadná, a helyes érték **könyvelői kérdés**;
  - a módosító bizonylat napja: a visszáru napja és az eredeti bizonylat napja közül a NAV mindkettőt elfogadja, a sandbox nem dönt;
  - az Áfa tv. szerinti tételenkénti kerekítés: a POS oldal számítása, a beküldésben nincs ÁFA, a NAV nem ellenőrzi.

### Nyitva marad

- Beküldött adatszolgáltatás módosítása és érvénytelenítése (`/receipt/modify`, `/receipt/invalidate`), jelenleg `already_submitted_with_different_data` blokkol.
- A sorszámtartomány folytonosságának ellenőrzése (a NAV csak a kezdő sorszámot kéri; hézag figyelmeztetés nincs).
- Éles NAV: nincs megvalósítva, külön tulajdonosi döntés és külön kód.
- A sandbox viselkedése a fenti „Sandbox-próba eredménye” szerint igazolt (hitelesítés, `create`, `list`, `total`-tűrés, nullás sor, sorszámformátum, kategórianév, `requestId`); nyitott marad az 5 forintos kerekítés (könyvelői kérdés), a módosító bizonylat napja és az Áfa tv. szerinti kerekítés. Automatikus teszt NAV-hívást nem végez (minden teszt `Http::fake`-kel fut).
