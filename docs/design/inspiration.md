# Design-ihlet: referenciák, a jelenlegi felületek és az AI-slop ellenszer

Állapot: javaslat, a Tulajdonos áttekintésére (2026-12-14). Docs-only; kódot, konfigurációt, képet nem tartalmaz és nem tárol a repó.

Kapcsolódó dokumentumok: [`brand-proposal.md`](brand-proposal.md) (arculatirányok és ajánlás), [`../website-brief.md`](../website-brief.md) (a marketing oldal már rögzített brief-je), [`../assets/vendolum-brand-book.pdf`](../assets/vendolum-brand-book.pdf) (márkakönyv v1.0).

## 0. Forrás és korlát

- **Nem nyitottam meg élőben a linkeket.** A referenciák értékelése a nyilvános oldalak általános ismeretén alapul, nem friss megfigyelésen. A URL-ek ellenőrizendők, mielőtt a csapat hivatkozik rájuk. A „jó” és a „ne” oszlop mintázat-szintű, nem képernyőképes elemzés.
- **Képet nem töltöttem le és nem tároltam.** A repóban lévő referenciakép (`docs/assets/design-reference-vendolum.webp`) egy dashboard-minta; ezt csak olvasatként vettem figyelembe (lásd 3. pont).
- **A márkakönyv PDF-et** szövegként olvastam ki (`pdftotext`), a képes oldalakat nem tudtam renderelni (nincs `pdftoppm` a gépen). A színkódok és a tipográfia a szövegből jöttek; vizuális ellenőrzés még hiányzik.
- **Dribbble:** konkrét shot-URL-t nem adok, mert nem nyitottam meg a shotokat. A keresőoldalak (lásd 2. pont) kiindulópontnak jók; a konkrét shotokat a Tulajdonos válassza ki.

## 1. Referenciák

Minden tétel: név, publikus URL, mit csinál jól, mit NE vegyünk át. A „NE” oszlop a fontosabb: a legtöbb referencia egy-két elemében jó, a többi részét kerüljük.

### A. Modern POS, kassza, készlet, számlázó (SaaS back-office)

**A1. Lightspeed Retail**
- URL: https://www.lightspeedhq.com/pos/retail/
- Jó: a termék- és készletnézet sűrű, szűrhető táblázat; a telephelyek és a készletszintek egy nézetben kezelhetők. Jó minta a leltár- és készletlistához.
- NE: a marketing oldal zsúfolt, sok rövid ígéret egymás mellett; a színes jelzések egyszerre sok állapotot jelölnek. Nálunk legfeljebb három állapotszín (lásd `brand-proposal.md`, 4. pont).

**A2. Square (POS és dashboard)**
- URL: https://squareup.com/us/en/point-of-sale
- Jó: a kassza-nézet nagy érintési célokkal, kevés szöveggel, egy fő művelettel a képernyőn. A kasszás felület ideális minta a pultnál állva használt képernyőkhöz.
- NE: a dashboardon keveredő kiskereskedelmi ajánlatok és promóciós kártyák; a kassza és a kereskedői eszközök ne ugyanazon a képernyőn versenyezzenek.

**A3. Stripe Dashboard**
- URL: https://stripe.com (a dashboard bejelentkezés után érhető el; a publikus oldal a stílusról ad képet)
- Jó: a számok rendezett megjelenítése (táblázatos számjegyek, egyértelmű pozitív/negatív jelölés), az üres állapot mint következő lépés („első lépések”), a kereshető, egységes adatlisták.
- NE: a nagyon kicsi másodlagos szöveg és a finom szürkék alacsony kontraszttal; a túl sok szint a navigációban.

**A4. Xero**
- URL: https://www.xero.com
- Jó: a számlalista státuszcímkékkel (vázlat, jóváhagyott, fizetett) és a számla-előnézet úgy, mint a végleges dokumentum. A státuszok egy helyen, egy jelölésrendszerrel.
- NE: a mély menüszerkezet; a számlázó és a könyvelés nyelvezete nem egyezik a kisboltos felhasználóéval.

**A5. Billingo** (magyar versenytárs)
- URL: https://www.billingo.hu
- Figyelendő: magyar fogalmak és mezőnevek (teljesítés dátuma, fizetési mód, ÁFA-kulcs), a magyar számlázás szokásos sorrendje. Az ügyfél ezt ismeri, ezért érdemes a mezőneveket hasonlóan írni.
- NE: a régi, sok menüpontos elrendezés; a nem releváns modulok (pl. a széles kínálat) egyidejű kiemelése.

**A6. Számlázz.hu** (magyar versenytárs)
- URL: https://www.szamlazz.hu
- Figyelendő: a számlakiállítás „egy képernyőn minden mező” elve, a világos mezőcímkék.
- NE: a sűrű, kevés vizuális hierarchiájú űrlap; a több-oszlopos, apró betűs kitöltőlap.

### B. Szolgáltatási (service business) és foglalási felületek

**B1. Jobber**
- URL: https://www.getjobber.com
- Jó: a fő művelet (a „következő lépés”) mindig egy gomb; az ügyfél előzményei és a munkalap egy helyen. A szolgáltatóknak szóló felület nem díszes, a munka a fókusz.
- NE: a termékoldal ikonos kártyasora (ugyanaz a három-hat kártya, mint sok sablonban).

**B2. Fresha**
- URL: https://www.fresha.com
- Jó: az időrács és a szolgáltatáskártyák áttekinthetősége; a foglalási folyamat lépései világosak.
- NE: a fogyasztói oldal promóciós zaja, a kategóriakártyák mögötti dekoratív blokkok.

**B3. Calendly**
- URL: https://calendly.com
- Jó: a visszafogott, funkcionális űrlap és az időpont-választó; kevés döntés egy képernyőn. Az ügyfél (vásárló) oldalának mintája.
- NE: a túl sok üres tér és a generikus illusztrációk.

**B4. Cal.com**
- URL: https://cal.com
- Jó: nyílt, minimalista termékfelület; jól olvasható űrlapok és állapotok (aktív, letiltott, hibás). Az űrlapstílus és a fókusz-állapotok mintája.
- NE: a túl sok szürke szöveg kontraszt nélkül; a fejlesztői nyelvezet a végfelhasználónak.

### C. Marketing oldal (landing, árazás, első benyomás)

**C1. Linear**
- URL: https://linear.app
- Jó: fegyelmezett színhasználat (sok semleges, kevés kiemelés); a marketing és a termékképernyő ugyanazt a nyelvet beszéli; valós alkalmazás-képek.
- NE: a túl halvány szürke szöveg és a hero-effektek; a látványos animáció nem a mi stílusunk.

**C2. Basecamp**
- URL: https://basecamp.com
- Jó: emberi, tegező-közeli hangnem; egyszerű, egyértelmű CTA-k; nincs gradiens-hero. A magyar tegező szöveg írásához jó referencia.
- NE: a játékos, humoros hangnem túltolása egy számlázó termékben.

**C3. Plausible**
- URL: https://plausible.io
- Jó: az árazási oldal őszinte, egy világos táblázat, és egyértelmű, mit kap az ügyfél. Az árazási szakasz mintája.
- NE: a rövid, általános szlogenek, amelyek bármelyik terméken állhatnának.

**C4. Mercury**
- URL: https://mercury.com
- Jó: a bizalom és a biztonság szakasz konkrét állításokkal és jogi hivatkozásokkal; a banki felület csendes, nem zsúfolt. A bizalmi szakasz mintája.
- NE: a sok marketing-ikon és az üveg-effektek (glassmorphism).

**C5. Shopify POS (termékoldal)**
- URL: https://www.shopify.com/pos
- Jó: a kassza bemutatása valós képernyőkkel és egymás utáni lépésekkel; a termékoldal szakaszai konkrétak.
- NE: a sok színes szakaszváltás és a hardverfotók zsúfolt galériája (stock-jellegű képek).

### 2. Dribbble (ihlet, nem másolás)

Keresőoldalak, mint kiindulópont (nem konkrét shot):
- https://dribbble.com/search/pos-dashboard
- https://dribbble.com/search/invoice-dashboard
- https://dribbble.com/search/inventory-management

Szabály: az alkotók munkáját nem másoljuk, nem töltünk le képeket, és a shot-URL-eket a Tulajdonos válassza ki, majd kézzel vegyük fel ide. Javasolt szűrés: a valós adatot mutató (nem díszített) dashboard, a táblázatos készletnézet, a kasszanézet.

## 3. Mit érdemes a referenciaképből átvenni (és mit nem)

A `design-reference-vendolum.webp` egy dashboard-minta. Ebből érdemes:
- a táblázat rendje (fejléc, elválasztó, számok jobbra igazítva);
- a KPI-kártyák szerkezete (cím, nagy szám, változás-jelölő kis chippel);
- a vonaldiagram halvány összehasonlító vonallal és tooltippel;
- a kártyasarkok és a világos felület kezelése.

Ne vegyük át:
- a kék-lila „Upgrade to Premium” gradiens kártyát (AI-slop, és nem releváns egy kisboltnak);
- a lebegő, döntött „Add widget” kártyát (dekoratív mozgás);
- a lebegő kék AI-gömböt és az „Ask me anything” AI-asszisztens-kártyát, amíg nincs mögötte valós, jóváhagyott funkció;
- a mintában szereplő márkanevet és avatar-képeket.

## 4. AI-slop ellenszer

### 4.1 Mitől lesz egy oldal generikus, „AI-szerű”

Ezek a jegyek együtt jelzik, hogy egy oldal sablonból vagy gépi mintából készült. Egyenként nem baj; együtt a bizalmat rontják.

1. **Általános gradiens-hero:** lila–kék átmenet, fehér szöveg rajta, üres háttér-blobok.
2. **Ugyanaz a három (vagy hat) ikonos kártya:** ikon, cím, két mondat, mindegyik azonos magasságú. A mi marketing oldalunkon ez a Features (6 kártya) és a Trust (5 soros lista) szakaszban már megjelenik.
3. **Üres szlogenek:** „A jövő kereskedelme”, „Egyszerűen, gyorsan, okosan”. Bármely termék mondhatná.
4. **Stock-fotók:** mosolygó kereskedők, hajtogatott laptop, elvont kéz.
5. **Túl sok lila–kék gradiens és üveg-effekt** (glassmorphism), különösen kártyákon és gombokon.
6. **Felesleges animáció:** lebegő blobok, folyamatosan mozgó ikonok, parallax, amely semmit nem mond.
7. **Kitalált ügyfélvélemények** név nélkül vagy kitalált névvel, csillagokkal. Ezeket ne használjuk, amíg nincs valós, engedélyezett vélemény.
8. **Kitalált számok:** „10 000+ elégedett bolt”, „99,9%” — csak akkor, ha mérhető és igazolható.
9. **Sablon-hangnem:** „Fedezd fel”, „Vedd át az irányítást”, „Lépj a következő szintre”.
10. **Az AI-asszisztens díszként:** gömb, villogó animáció, „Ask me anything” beviteli mező, valós funkció nélkül.

### 4.2 Mit csinálunk helyette

- **Valós termékképernyők.** A hero-ban és a funkciószakaszokban a tényleges kassza-, készlet- és számlázó képernyő, nem illusztráció. A jelenlegi `ProductPreview.vue` már így indul, de demo-adattal; ezt ki kell egészíteni valós képernyőképekkel (a demo-adatot megtartva, egyértelmű „Példa” címkével).
- **Konkrét állítás, amit ellenőrizni lehet.** Például: „Nyugta és ÁFA-bontás egy kattintással”, ha a funkció élesben van. Olyan szám, amelyet ellenőrizhetünk, vagy ne szerepeljen.
- **Magyar piac, magyar kontextus.** NAV, ÁFA-kulcsok, Számlázz.hu, a magyar bolti szokások (napi zárás, nyugta). Ez nem díszítés, hanem bizalmi elem.
- **Következetes rács.** Nem minden szakasz három kártya. Váltson a szakaszok ritmusa: szöveg + kép, táblázat, kétoszlopos lista, egy nagy kép.
- **Erős tipográfia.** Egy jól méretezett címsor, sok fehér tér, a szöveg sorhossza olvasható (kb. 60–75 karakter).
- **Szándékos színhasználat.** A kobalt csak a fő műveletre és a kiemelésre; a többi semleges (navy, steel, cloud). Az állapotszínek (mint, amber, piros) funkcionális jelzések, nem díszek.
- **Tényleges bizalmi elemek:** NAV-kapcsolat (csak ha élő), adatkezelési tájékoztató, adatmentés (a `docs/backup.md` szerint), magyar nyelvű támogatás (csak ha van ilyen csatorna és válaszidő), jogosultsági szint leírása.
- **Animáció: csak állapotjelzés.** Gomb-visszajelzés, betöltés, finom átmenet. Nincs folyamatos háttér-mozgás.

### 4.3 Ellenőrző lista a marketing oldal változtatásaihoz

- Van-e minden állítás mögött valós, élő funkció? (Ha nincs, „hamarosan” vagy kikapcsolva.)
- Van-e valós képernyőkép a főbb szakaszokban?
- Szerepel-e szám, amely mérhető és igazolható?
- Van-e ikonos kártyasor egymás után két szakaszban? (Ha igen, az egyiket cseréljük.)
- Van-e gradiens, üveg-effekt, lebegő mozgás? (Ha igen, indokolni kell.)

## 5. Mit érdemes a jelenlegi felületeken megnézni

A lista a repó kódjából készült (nem találgatásból). Max. 10 pont, prioritás szerint.

1. **`/app` irányítópult (`resources/js/pages/Dashboard.vue`):** még a Laravel starter kit négy `PlaceholderPattern` (csíkos minta) doboza van, nincs valós adat. Ez a bejelentkezés utáni első oldal, ezért a legfontosabb cserélni.
2. **Gombok színe:** a közös `Button` alapváltozata a `bg-primary` tokent használja (`resources/css/app.css`, `:root`: `--primary: oklch(0.205 0 0)`, semleges sötétszürke), míg a marketing gombok a cobalt `brand-accent` tokent. Két elsődleges szín van a rendszerben; a kettőt egyesíteni kell.
3. **Állapotszínek kódban, nem tokenként:** `bg-amber-*`, `text-amber-*`, `border-amber-*` több mint 30 sorban a `resources/js/pages/` alatt (pl. `pos/Index.vue` figyelmeztető blokk). A márkapalettában nincs amber; funkcionális állapotszín-tokenekre kell átírni.
4. **Sűrű táblázatok, kicsi betűk:** `pos/Closings.vue` (4 tábla), `pos/Show.vue`, `pos/ClosingShow.vue` és a POS-oldalak nagy része `text-xs` szöveget használ a táblázat-cellákban. Pultos használathoz kellenek nagyobb sorok és érintési célok (a `pos-terminal/` külön SPA, ott más szabály érvényes).
5. **Üres állapotok:** a listaoldalak többségén van (pl. `inventory/Stock.vue`, `pos/Index.vue`, `purchasing/Index.vue`), de az új bérlő első belépésekor nincs „első lépések” jellegű üres állapot a `/app`-on és a kasszánál. Ez a legnagyobb nyereség.
6. **Marketing: demo-adat a kódban:** `components/marketing/ProductPreview.vue` fix számokat használ (napi forgalom, 12%-os változás, 38 nyugta, 152 600 Ft). A címke („Példa vezérlőpult”) jelzi, hogy minta; az állandó számok nem szabad, hogy valós állításnak látsszanak.
7. **Marketing: állítások modul-fedezet nélkül:** a `lang/hu.json` szövege NAV Online Számla-adatszolgáltatást („beépítve”), AI Copilotot és WooCommerce-szinkront ígér. A tárban nincs AI modul; a NAV-adatszolgáltatás modulja nincs (az `InvoicingNavIncoming` a bejövő számlákat kezeli); a `ChannelsWooCommerce` motor-váz (C4). Pilot előtt mindegyik állítást egyenként ellenőrizni kell.
8. **Marketing: ikonos kártyasorok:** a `FeatureSection.vue` (6 kártya) és a `TrustSection.vue` (5 soros ikonlista) egymás után, hasonló ritmusban áll. Ez a sablon-benyomás fő forrása; a `Welcome.vue` szakaszsorrendje is ezt követi.
9. **Marketing: „kipróbált visszaállítás” állítás:** a `welcome.trust.backup.description` kipróbált visszaállítást ír. Az állítás csak akkor marad, ha a `docs/backup.md`-ben van dokumentált és lefuttatott visszaállítás-próba (ezt a kódból nem igazoltam).
10. **Sötét mód tokenek:** az `app.css`-ben van sötét mód (`--brand-surface: #0b1120`, `--brand-card: #0f172a`), a marketing oldal pedig a `brand-*` tokeneket használja. A két mód nincs végigtesztelve a teljes felületen; a sötét módot csak a belső felületeken érdemes első körben nézni.

## 6. Nyitott kérdések és mi nincs meg

- **Nincs megnyitott nyilvános oldal:** a 15 referencia URL-jét nem ellenőriztem élőben; a „jó/ne” értékelés általános ismeretből származik.
- **Dribbble:** nincs konkrét shot-URL, csak keresőoldalak.
- **Márkakönyv:** a PDF képes oldalait nem láttam; a színeket és a tipográfiát a kinyert szövegből vettem. Vizuális egyeztetés kell.
- **Kontraszt-számok:** a `brand-proposal.md`-ben szereplő arányok kézzel számoltak (WCAG 2.1, relatív luminancia); eszközzel (pl. böngésző-DevTools) ellenőrizendők.
- **Állítások (4.3 és 5/7. pont):** a Tulajdonos döntése, melyik állítás marad a pilot előtt, és melyik kerül „hamarosan” vagy rejtett állapotba.
