# Arculatjavaslat: Vendolum (marketing oldal és felület)

Állapot: javaslat, döntésre vár (2026-12-14). Docs-only; kódot nem módosít.

Alap: a márkakönyv v1.0 ([`../assets/vendolum-brand-book.pdf`](../assets/vendolum-brand-book.pdf)) és a [`../website-brief.md`](../website-brief.md), amelynek színei, tipográfiája és megkötései érvényesek. Az ihletforrásokat és az AI-slop listát a [`inspiration.md`](inspiration.md) tartalmazza.

Korlát: a márkakönyv képes oldalait nem tudtam renderelni (nincs `pdftoppm`), a színeket és a tipográfiát a kinyert szövegből vettem. A kontraszt-arányokat kézzel számoltam (WCAG 2.1 relatív luminancia), ezeket eszközzel is ellenőrizni kell.

## 1. Amit nem vitatunk (már rögzített)

- Paletta: Cobalt `#2563EB`, Navy `#0F172A`, Steel `#64748B`, Cloud `#E2E8F0`, Soft White `#F8FAFC`, Mint `#34D399`.
- Tipográfia: Inter 400 / 500 / 600 / 700, 8 px-es rács, kártyasarok 12–16 px.
- Logó: V monogram, védőtér, nincs torzítás, forgatás, árnyék.
- Hangulat (brief): világos, moduláris, kevés szín, egy kobalt hangsúly; gradiens csak a logóban; nincs üvegszerű panel és folyamatos animáció.

## 2. Három irány

| | A. Nyugodt precíz | B. Meleg kisbolti | C. Éles modern |
|---|---|---|---|
| Lényeg | A rendszer megbízható, nem akar többet mondani, mint amit tud. | A bolt barátságos, a szöveg és a felület közel van a pulthoz. | Határozott, nagy kontrasztú, „termék-első”. |
| Szín | A palettán belül; navy szöveg, kobalt csak a fő műveletre. | A palettából indul, de meleg semleges felület kell hozzá (ez eltér a márkakönyvtől). | Navy dominál; a kobalt nagy sávban is megjelenik. |
| Forma | 12 px kártya, vékony Cloud keret, sok fehér tér; a marketingben pill gomb. | 16 px kártya, kerekebb gombok, nagyobb betű a pulton. | 4–8 px sarok, éles vonalak, nagy számok, kevés árnyék. |
| Hangnem | Tegező, tömör, konkrét („Nincs még termék. Adj hozzá az elsőt.”). | Melegebb, bolti példák („a pultnál”, „a nyitás előtt”). | Rövid, ítélkező mondatok („Nincs több kézi leltár.”). |
| Kockázat | Kevésbé látványos az első pillanatban; a valós képernyők viszik a hatást. | Eltér a márkakönyvtől; más színek kellenek, ezt jóvá kell hagyni. | A „tech SaaS” sablonba csúszik, könnyen AI-slop benyomást kelt. |

## 3. Ajánlás: A. Nyugodt precíz

Miért A:
- A márkakönyv és a website-brief eleve ebbe az irányba mutat (világos felület, fehér kártya, egy kobalt hangsúly), így nem kell új színt kitalálni.
- A magyar számlázó és a NAV-kapcsolat bizalmi téma: a nyugodt, pontos felület erősebb, mint a látványos.
- A pilot ügyfél pultnál és irodában is használ majd táblázatot; a táblázat sűrűsége és a számok olvashatósága az A irányban a legjobb.
- A kisbolti meleget az A-ban a szöveg és a valós példák hozzák, nem a színek. Ezt B-ből vesszük át, a palettát nem bontjuk meg.

Mikor lenne B a jobb: ha a pilot során kiderül, hogy a boltosok zavarónak érzik a hideg, „irodai” felületet. Akkor a B-ből a felületi meleg (semleges tónus) és a kerekebb sarkok jöhetnek be, külön jóváhagyással.

C-t nem ajánlom: a navy-kobalt nagy felületű használata a legközelebb viszi a termékünket a sablonos SaaS-hez, és az AI-slop listán szereplő jegyek közül több (sötét háttér, éles kék, „tech” hangulat) így jelenik meg.

## 4. Színek (A irány, kódokkal)

| Szerep | Hex | Használat | Kontraszt (számolt) |
|---|---|---|---|
| Kobalt | `#2563EB` | fő gomb, aktív menüpont, kiemelt szám, fókuszgyűrű | fehéren ~5,2:1 (AA normál szöveg); a fehér szöveg kobalt gombon ugyanennyi |
| Kobalt hover | `#1D4ED8` | gomb hover (a brief jóváhagyott származtatása) | — |
| Navy | `#0F172A` | címsor, törzsszöveg, sötét felület | fehéren ~17,8:1 |
| Steel | `#64748B` | másodlagos szöveg, táblázat-fejléc, súgó | fehéren ~4,8:1 (AA); Cloud-on már nem (~3,8:1), ezért Cloud felületen ne legyen szöveg |
| Cloud | `#E2E8F0` | vonal, keret, elválasztó, inaktív sáv | nem szövegszín |
| Soft White | `#F8FAFC` | oldalháttér | — |
| Fehér | `#FFFFFF` | kártya | — |
| Mint | `#34D399` | pozitív jelzés: pötty, ikon, kis háttér | fehéren ~1,9:1; **nem lehet szöveg** (a brief szabálya) |

Állapotszínek (funkcionális, nem díszítés): a palettában nincs piros és sárga. A pilot előtt két származtatott sötét árnyalat kell, külön jóváhagyással:
- figyelmeztetés: javasolt `#B45309` (amber-700 jellegű), szöveg és keret, háttér `#FFFBEB`;
- hiba: javasolt `#B91C1C` (red-700 jellegű), szöveg és mezőkeret, háttér `#FEF2F2`.
A pozitív állapot szövege: sötét zöld (javasolt `#047857`), mert a Mint szövegként nem olvasható. Ezek kontrasztját eszközzel kell ellenőrizni; a jelenlegi kódban az amber-színek közvetlenül szerepelnek (lásd [`inspiration.md`](inspiration.md) 5. pont, 3. tétel), ezt tokenre kell cserélni.

Szabály: legfeljebb három állapotszín egy képernyőn. Több állapotot szöveggel és ikonnal különböztessünk meg, ne színnel.

Sötét mód (a brief szerint, származtatott): háttér `#0B1120`, kártya `#0F172A`, vonal `#1E293B`, másodlagos szöveg `#94A3B8`. Ezt csak a belső felületen kell első körben nézni.

## 5. Tipográfia és licenc

- **Elsődleges: Inter** (a márkakönyv szerint). Licenc: SIL Open Font License 1.1 (OFL). Ez ingyenes, kereskedelmi használatra is, a webalkalmazásba csomagolható; a betűfájlokkal együtt a licencszöveget meg kell tartani (a `@fontsource/inter` csomag tartalmazza; a csomag LICENSE fájlját a telepítés után ellenőrizni kell).
- **Számok:** az Inter `tnum` OpenType funkciója (táblázatos, egyforma szélességű számjegyek). Pénzösszeg, mennyiség, dátum táblázatban: `font-variant-numeric: tabular-nums`. Ez kötelező a táblázatokban, hogy az oszlopok függőlegesen összeigazodjanak.
- **Azonosítók (cikkszám, nyugtaszám, vonalkód):** monospace. Javaslat: JetBrains Mono (SIL OFL 1.1) vagy IBM Plex Mono (SIL OFL 1.1). A jelenlegi kód a `font-mono` osztályt már használja (pl. a POS-táblázatban).
- **Alternatíva (nem ajánlott):** IBM Plex Sans vagy Source Sans 3 (mindkettő OFL). Váltani a márkakönyv módosítását jelentené; csak akkor, ha az Inter-rel valódi probléma van a magyar ékezetekkel vagy az olvashatósággal (ilyet a kódból nem láttam).
- **Skála** (a briefből, kiegészítve):
  - marketing hero: 48–56 px desktopon (a briefben a címsor 32–40 px; a hero ennél nagyobb lehet, ezt a briefben módosítani kell);
  - szakaszcím: 32–40 px, 700;
  - alcím: 18–24 px, 500;
  - kártyacím: 16–18 px, 600;
  - törzs: 16 px a marketingben, 14–15 px az irodai felületen;
  - táblázat: 14 px, a fejléc 12–13 px, Steel, 500;
  - pulton (kassza): minimum 16 px a termékneveknél és az összegeknél.
- Sorhossz: 60–75 karakter a marketing szövegnél.

## 6. Ikonkészlet

- **Lucide** (`@lucide/vue`, már a projektben). Vonalvastagság 1,75 (a brief „vékony vonal” kívánalmához közel), méret 16–20 px.
- Nincs emoji a felületen és a marketingben; nincs töltött ikon, kivéve az állapot-pöttyöt.
- **Kerüljük a „szikra” (sparkles) ikont az AI-funkciókhoz**: ez az AI-kliséké. A Copilotot semleges ikon jelölje (pl. clipboard-check), és a felirat mondja meg, mit csinál.
- Domain-ikonok: kassza (scan-barcode), készlet (boxes), számla (file-text), NAV és ÁFA (landmark), jogosultság (users-round), adatvédelem (shield-check), mentés (database-backup). Ezek már használatban vannak a `TrustSection.vue` és a `FeatureSection.vue` szakaszban.

## 7. Gombok, táblázatok, űrlapok hangulata

**Gombok**
- Elsődleges: kobalt kitöltés, fehér szöveg; egy képernyőn egy elsődleges gomb.
- Másodlagos: fehér, Cloud keret, navy szöveg, hover Soft White.
- Veszélyes művelet (törlés): piros kitöltés csak a megerősítő párbeszédben; a listasorban szöveges gomb.
- Alak: a briefben a gombok teljesen kerekek. Javaslat: a marketingben (pill) maradjon; az irodai felületen (sok gomb egy sorban, űrlap mellett) 8–10 px sarok, mert a teljesen kerek gombok sűrű táblázat mellett túl sok vizuális zajt adnak. Ez eltérés a briefhez képest, jóváhagyandó.
- Fókusz: 2 px kobalt gyűrű, eltolással (a brief szerint).

**Táblázatok**
- Sorok: irodai nézetben 44–48 px; pultos nézetben 56 px minimum.
- Fejléc: Steel, 12–13 px, 500; alatta Cloud vonal. Nincs zebra-csíkozás; a sor hoverre Soft White.
- Számok: jobbra igazítva, tabular-nums.
- Állapot: pill, halvány háttér + sötét szöveg (a jelölés szöveggel is megvan; nem csak színnel).
- Üres táblázat: egy mondat, egy következő lépés gomb (lásd lent).
- Oszlopszám: legfeljebb 6–7 látható oszlop; a többi a részletes nézetbe.

**Űrlapok**
- Címke mindig látszik a mező fölött; a placeholder nem helyettesíti a címkét.
- Hibaüzenet a mező alatt, a hibás mező kerete állapotszínnel, plusz ikonnal és szöveggel.
- Magyar mezőnevek a számlázási szakkifejezésekkel (adószám, teljesítés dátuma, fizetési mód, ÁFA-kulcs), a Számlázz.hu és a Billingo szokásaihoz igazítva.
- Kötelező mező jelölése szöveggel („kötelező”), nem csak csillaggal.

**Üres állapotok**
- Egy mondat, ami megmondja, mi hiányzik; egy gomb, ami a következő lépést adja; ha van valós példa, egy képernyőkép-részlet.
- Példa: „Még nincs termék. Adj hozzá az elsőt, vagy tölts fel táblázatból.” — nem: „Úgy tűnik, itt még nincs semmi.”

## 8. Hangnem

- Magyar, tegező, tömör. Aktív ige, konkrét tárgy.
- A brief szerinti alap: letisztult, konkrét, nem hencegő.

| Jó | Kerülendő |
|---|---|
| „A nyugta elmentve.” | „Csodálatos! Sikeresen elmentetted a nyugtát!” |
| „Az ÁFA-kulcs hiányzik. Válassz egyet.” | „Oops, valami hiba történt.” |
| „Kasszázz böngészőből, telepítés nélkül.” | „Fedezd fel a jövő kereskedelmét!” |
| „A számlát a NAV felé adatszolgáltatjuk.” (csak ha élő) | „Teljes NAV-integráció, egy kattintással!” (ha nincs élő) |

Tilos vagy kerülendő: felkiáltójel, emoji, „egyszerű, gyors, okos” hármas, a magyar szövegben feleslegesen angol kifejezés, és minden olyan szám vagy vélemény, amelyet nem lehet igazolni.

## 9. A marketing oldal szerkezete (A irány)

1. **Hero:** „Kassza, készlet és számla egy helyen.” Valós kassza-képernyő (nem illusztráció), 14 napos próba és bemutató gomb.
2. **Egy nap a boltban:** a pulttól a számláig három lépés, mindegyiken egy valós képernyő.
3. **Funkciók:** három valós képernyő (kassza, készlet, számla), nem hat ikonkártya.
4. **Magyar szabályok:** ÁFA és NAV, csak az élő állításokkal.
5. **Árazás:** egy táblázat (Start, Üzlet, Prémium), nettó ár egyértelműen jelölve; a kiegészítők egy sorban.
6. **Bizalom és adatkezelés:** jogosultsági képernyő, adatmentés (ha van dokumentált próba), adatkezelési tájékoztató link, a valós támogatási csatorna.
7. **GYIK:** 4–6 kérdés (ÁSZF, adatkezelés, adatexport, kilépés, adatok törlése).
8. **Záró CTA:** próba vagy bemutató, a kapcsolat e-mail címe.

Vélemények: csak valós, engedélyezett vélemény kerülhet az oldalra; addig ez a szakasz nincs benne.

## 10. Döntések, amiket a Tulajdonos hoz meg

1. Irány: A (ajánlott), B vagy C.
2. A származtatott állapotszínek jóváhagyása (figyelmeztetés, hiba, pozitív szöveg).
3. Eltérések a briefhez: hero betűméret, irodai gombok sarka.
4. A marketing állítások listája: melyik marad, melyik „hamarosan” vagy rejtett állapotba kerül (lásd [`inspiration.md`](inspiration.md) 5. pont, 7. tétel, és 5. pont, 9. tétel).
5. Dribbble: 3–5 konkrét shot kiválasztása, a URL-ek a [`inspiration.md`](inspiration.md) 2. pontjába kézzel.
6. Vizuális egyeztetés: a márkakönyv képes oldalainak áttekintése (ezt a dokumentum nem tudta elvégezni).
