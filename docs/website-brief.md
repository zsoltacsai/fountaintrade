# Website (marketing oldal) – tervezési brief

Állapot: tervezés előtt. Az 1. szakasz elkészült (1.1–1.11), a `main`-en fut. Ez a dokumentum a nyilvános marketing oldal vizuális és tartalmi követelményeit rögzíti; a megvalósítás a Website modul első lépése.

## Cél

A termék neve a nyilvános felületen **Vendolum** (`vendolum.com`); a tárban és a kódban minden `FountainTrade` marad.

A `GET /` útvonalon (`home`, `resources/js/pages/Welcome.vue`) a Laravel starter kit bemutató oldala helyére igazi **Vendolum** marketing landing page kerüljön (a belső név marad FountainTrade, lásd `AGENTS.md` „Névhasználat”). Az oldal belépés nélkül elérhető, adatbázis-lekérdezés nélkül renderel, és a látogatót regisztrációra vagy kapcsolatfelvételre viszi.

## Technológiai keret

- Laravel 13 + Inertia + Vue 3, Tailwind v4 (Vite+), a meglévő shadcn-vue komponensek, `lucide-vue-next` ikonok.
- i18n: minden szöveg a `lang/hu.json` és a `lang/en.json` alatt, a `useI18n().t()` segítségével; magyar az elsődleges nyelv.
- Útvonal-segédek: Wayfinder (`@/routes`), ne kézzel írt URL.
- **Új npm-függőség nem kerülhet be.** Külső kép sem: gradiens, SVG, CSS-illusztráció.
- Reszponzív 360 px-től, sötét mód a meglévő tokenekkel, akadálymentesség (szemantikus címhierarchia, fókusz-állapotok, kontraszt, `alt` szövegek).

## Tartalom

1. **Hero:** „Kassza, készlet és számlázás egy helyen.” Alcím: magyar kisboltoknak, webshopoknak; felhőben, telepítés nélkül. Két gomb: „14 napos próba” (regisztráció) és „Bemutató kérése” (`mailto:contact@zsoltacsai.com`).
2. **Funkciók** (kártyák, a valós 1.6.0-s képességekkel, „(Demo)” felirat nélkül):
   - vonalkódos kassza, nyugta, napi zárás, kasszakezelés;
   - készlet, beszerzés, leltár, több telephely, vonalkód- és címkenyomtatás;
   - számlázás: Számlázz.hu és NAV Online Számla;
   - WooCommerce-szinkron és beérkező webshop-rendelések jóváhagyással;
   - törzsvásárlói program, kuponok, ajándékutalvány;
   - AI Copilot: napi intelligencia, emberi jóváhagyású beszerzési javaslatok.
3. **Árak** (nettó, induló marketing ár): Start 3 990 Ft/hó (€10.90), Üzlet 7 990 Ft/hó (€19.90), Prémium 14 990 Ft/hó (€39.90); Marketplace és AI kiegészítő +1 000 Ft/hó (+€3). 14 napos próba bankkártya nélkül.
4. **Bizalom:** magyar nyelv, magyar ÁFA és NAV, adatvédelem (GDPR), adatmentés és visszaállítás, több felhasználó jogosultságokkal.
5. **Zárás:** kapcsolat (`contact@zsoltacsai.com`), lábléc jogi hivatkozásokkal (ÁSZF, adatkezelés – a szövegek később készülnek, addig ne legyen halott hivatkozás).

## Vizuális irány (referencia)

A tulajdonos által küldött minta: [`docs/assets/design-reference.webp`](assets/design-reference.webp) (egy értékesítési dashboard képe). **A színvilágot, a tipográfiát és a formanyelvet vesszük át, a dashboard elrendezését nem** – a landing saját szerkezetű (hero, funkciók, árak, zárás). A mintából a márka- és terméknevet, a logót, a képernyőképeket nem másoljuk.

### Színek (a mintából mért értékek)

| Szerep | Hex | Használat |
|---|---|---|
| Mély erdőzöld (elsődleges sötét felület) | `#032313` | fejléc, lábléc, kiemelt sávok, sötét kártyák |
| Sötétzöld kártya | `#092C1B` | sötét háttéren lévő kártya, hero-panel |
| Lime (akcentus) | `#A1D61E` | CTA-gombok háttere, kiemelések, ikonok, jelvények |
| Lime világos tinták | `#AFDE3D`, `#B9E252`, `#C4E571` | diagramok, halvány akcentus-felületek |
| Teal / középzöld | `#295544`, `#1F5B44` | másodlagos adatjelölés, linkek sötét háttéren |
| Bézs / zsálya | `#D8D9C7`, `#DCDDCE` | puha szekció-háttér, „soft” kártyák |
| Narancs (figyelem) | `#FDA533` | csak kevés helyen: korlát, figyelmeztetés, „új” jelzés |
| Fehér / törtfehér | `#FFFFFF`, `#F9FAF9` | kártyák |
| Világos szürke (oldalháttér) | `#E9E9E9` | az oldal háttere a kártyák mögött |

Kontraszt: a lime **csak háttérként** használható sötétzöld szöveggel (a lime-on fehér szöveg nem olvasható); a lime-ot ne használd hosszú szövegre. A narancsot se szövegszínként.

### Tipográfia és forma

- Meglévő `Instrument Sans` marad; a minta geometrikus groteszkjének hangvételét a méretekkel és a betűközzel érjük el: nagy, félkövér számok (KPI-jellegű adatok), szoros betűköz a címekben, bő levegő.
- Nagy kerekítés: kártyák `16–24 px`, gombok `10–12 px`, jelvények teljesen kerekek.
- Puha, nagy sugarú árnyék a fehér kártyákon; a sötét zöld felületeken nincs árnyék, csak a lime akcentus.
- Ikonok: `lucide-vue-next`, vékony vonal, 20–24 px.
- Rács: 12 oszlop, 24 px-es belső margó, szekciók között 96–128 px függőleges tér.

### Hangulat

Nyugodt, „pénzügyileg rendezett” érzés: sötétzöld alap + lime kiemelés + fehér kártyák, sok levegővel. Kerüld a szivárványos gradienseket, az üvegszerű (glassmorphism) paneleket és a folyamatos animációkat; egy-egy finom belépő animáció (áttetszőség + 8 px eltolás) elfér.

### Sötét mód

A sötét mód alapja a `#032313` (háttér) és a `#092C1B` (kártya); a lime akcentus marad, a szöveg `#F3F7F0`, a másodlagos szöveg `#A9BCB0`. A bézs szekciók sötét módban `#123322` tónusra váltanak.

## Megkötések

- Ne legyen generikus „AI-os” megjelenés: kerüld a lila-kék gradiens–üvegszerű kártya–villogó animáció kombinációt, a túl sok emojit és a kész sablon hangvételét.
- A meglévő design tokenek és tipográfia használata; a szolgáltató a Fountainbridge, a termék neve a felületen **Vendolum** (`vendolum.com`), a belső név FountainTrade.
- A szöveg tegező, magyar, tömör; az angol változat ugyanaz a tartalom.
- Teljesítmény: nincs nagy kliensoldali függőség, nincs videó, a betűk a meglévő `@fontsource` csomagból jönnek.

## Leszállítandó

- Az új `resources/js/pages/Welcome.vue` (és a hozzá tartozó komponensek), a nyelvi kulcsok mindkét nyelven.
- Statikus előnézet: `docs/marketing-preview.html`, hogy böngészőben azonnal megnézhető legyen, Laravel nélkül.
- PR a `feature/website-landing` ágon, magyar leírással, a `docs/definition-of-done.md` ellenőrzőlistájával, AI-hivatkozás nélkül.

## Elfogadási feltételek

- A `/` bejelentkezés nélkül 200-at ad, és a `Welcome` komponenst rendereli (`EntryPointsTest` bővítése: a hero szövege és a nyelvi kulcsok jelenléte).
- Minden új szöveg kulccsal szerepel `hu` és `en` alatt, a `ft:i18n:check` zöld.
- A `CI Gate` zöld (lint, static, tests, frontend, deploy, compat); a helyi CI a fejlesztőgépen sudo nélkül nem indul, ezért a GitHub CI a mérvadó.
- Reszponzivitás és akadálymentesség kézi ellenőrzése 360 px, 768 px és 1440 px szélességen, világos és sötét módban.
