# Website (marketing oldal) – tervezési brief

Állapot: tervezés előtt. Az 1. szakasz elkészült (1.1–1.11), a `main`-en fut. Ez a dokumentum a nyilvános marketing oldal vizuális és tartalmi követelményeit rögzíti; a megvalósítás a Website modul első lépése.

## Cél

A termék neve a nyilvános felületen **Vendolum** (`vendolum.com`, jelmondat: „Clarity in commerce.”); a tárban és a kódban minden `FountainTrade` marad.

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
   - vonalkódos kassza, blokk, napi zárás, kasszakezelés;
   - készlet, beszerzés, leltár, több telephely, vonalkód- és címkenyomtatás;
   - számlázás: Számlázz.hu és NAV Online Számla;
   - WooCommerce-szinkron és beérkező webshop-rendelések jóváhagyással;
   - törzsvásárlói program, kuponok, ajándékutalvány;
   - AI Copilot: napi intelligencia, emberi jóváhagyású beszerzési javaslatok.
3. **Árak** (nettó, induló marketing ár): Kezdő 5 990 Ft/hó (€16.90), Üzlet 12 990 Ft/hó (€34.90), Prémium 24 990 Ft/hó (€67.90), a D29 szerint; Marketplace és AI kiegészítő +1 000 Ft/hó (+€3, a D29 kiegészítő-árai a mérvadók). 30 napos próba bankkártya nélkül.
4. **Bizalom:** magyar nyelv, magyar ÁFA és NAV, adatvédelem (GDPR), adatmentés és visszaállítás, több felhasználó jogosultságokkal.
5. **Zárás:** kapcsolat (`contact@zsoltacsai.com`), lábléc jogi hivatkozásokkal (ÁSZF, adatkezelés – a szövegek később készülnek, addig ne legyen halott hivatkozás).

## Vizuális irány (referencia)

A forrás a hivatalos arculati kézikönyv: [`docs/assets/vendolum-brand-book.pdf`](assets/vendolum-brand-book.pdf) (v1.0, 2026). Hangulati minta: [`docs/assets/design-reference-vendolum.webp`](assets/design-reference-vendolum.webp) (egy dashboard képe); **a színvilágot, a tipográfiát és a formanyelvet vesszük át, a dashboard elrendezését nem**, a mintából nevet, logót, képernyőképet nem másolunk. Ez a szakasz a korábbi zöld–lime irányt váltja (2026-11-29).

### Színek (hivatalos paletta)

| Név | Hex | Használat a landingen |
|---|---|---|
| Cobalt | `#2563EB` | elsődleges gomb, kiemelés, ikonok, aktív adat |
| Navy | `#0F172A` | szöveg, sötét felület (kiemelt árkártya, záró sáv) |
| Steel | `#64748B` | másodlagos szöveg |
| Cloud | `#E2E8F0` | vonalak, keretek, halvány felület, inaktív oszlopok |
| Soft White | `#F8FAFC` | oldalháttér, szöveg sötét felületen |
| Mint | `#34D399` | pozitív jelzés (növekedés, „kész”, pipák) – csak háttérként vagy jelként, szövegszínként nem (fehéren nem olvasható) |

A kártyák fehérek (`#FFFFFF`). A palettán kívül csak származtatott árnyalat használható (jóváhagyva: Zsolt, 2026-11-29): kobalt hover `#1D4ED8`, másodlagos szöveg sötét felületen `#CBD5E1`; sötét mód (a kézikönyv nem rögzíti): háttér `#0B1120`, kártya `#0F172A`, vonal `#1E293B`, másodlagos szöveg `#94A3B8`.

### Tipográfia és forma

- **Inter** (`@fontsource/inter`), 400 / 500 / 600 / 700. Logófelirat és címsor 700 (32–40 px), alcím 500 (18–24 px), kártyacím 600, törzsszöveg 400 (14–16 px), menü és gomb 500 (14–16 px).
- 8 px-es rács; kártyasarok 12–16 px; gombok és jelvények teljesen kerekek.
- Logó: V monogram (bal szár kobalt, jobb szár mentából kobaltba), mellette „Vendolum” Inter Bold. Forrásfájlok: [`docs/assets/vendolum-logo.png`](assets/vendolum-logo.png), [`docs/assets/vendolum-emblem.png`](assets/vendolum-emblem.png); a felületen a monogram az emblémából kirajzolt SVG (`MarketingLogo.vue`). Védőtávolság a jel szélességének legalább ¼-e; embléma min. 24 px (ajánlott 32 px); teljes logó min. 120 px. Nem torzítjuk, nem forgatjuk, nem kap árnyékot.
- Ikonok: `@lucide/vue`, vékony vonal, 16–20 px.

### Hangulat

Világos, moduláris, letisztult adatvizualizáció: fehér kártyák Soft White háttéren, sok levegővel, egy kobalt hangsúly. Gradiens csak a logóban; üvegszerű panel és folyamatos animáció nincs.

## Megkötések

- Ne legyen generikus „AI-os” megjelenés: kerüld a lila-kék gradiens–üvegszerű kártya–villogó animáció kombinációt, a túl sok emojit és a kész sablon hangvételét.
- Az arculati kézikönyv színei és tipográfiája; a szolgáltató a Fountainbridge, a termék neve a felületen **Vendolum** (`vendolum.com`), a belső név FountainTrade.
- A szöveg tegező, magyar, tömör; az angol változat ugyanaz a tartalom.
- Teljesítmény: nincs nagy kliensoldali függőség, nincs videó, a betűk `@fontsource` csomagból jönnek (Inter; a csomag felvételét Zsolt jóváhagyta, 2026-11-29).

## Leszállítandó

- Az új `resources/js/pages/Welcome.vue` (és a hozzá tartozó komponensek), a nyelvi kulcsok mindkét nyelven.
- Statikus előnézet: `docs/marketing-preview.html`, hogy böngészőben azonnal megnézhető legyen, Laravel nélkül.
- PR a `feature/website-landing` ágon, magyar leírással, a `docs/definition-of-done.md` ellenőrzőlistájával, AI-hivatkozás nélkül.

## Elfogadási feltételek

- A `/` bejelentkezés nélkül 200-at ad, és a `Welcome` komponenst rendereli (`EntryPointsTest` bővítése: a hero szövege és a nyelvi kulcsok jelenléte).
- Minden új szöveg kulccsal szerepel `hu` és `en` alatt, a `ft:i18n:check` zöld.
- A `CI Gate` zöld (lint, static, tests, frontend, deploy, compat); a helyi CI a fejlesztőgépen sudo nélkül nem indul, ezért a GitHub CI a mérvadó.
- Reszponzivitás és akadálymentesség kézi ellenőrzése 360 px, 768 px és 1440 px szélességen, világos és sötét módban.
