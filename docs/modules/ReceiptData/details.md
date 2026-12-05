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
