# Website (marketing oldal) – tervezési brief

Állapot: tervezés előtt. Az 1. szakasz elkészült (1.1–1.11), a `main`-en fut. Ez a dokumentum a nyilvános marketing oldal vizuális és tartalmi követelményeit rögzíti; a megvalósítás a Website modul első lépése.

## Cél

A `GET /` útvonalon (`home`, `resources/js/pages/Welcome.vue`) a Laravel starter kit bemutató oldala helyére igazi FountainTrade marketing landing page kerüljön. Az oldal belépés nélkül elérhető, adatbázis-lekérdezés nélkül renderel, és a látogatót regisztrációra vagy kapcsolatfelvételre viszi.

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

## Megkötések

- Ne legyen generikus „AI-os” megjelenés: kerüld a lila-kék gradiens–üvegszerű kártya–villogó animáció kombinációt, a túl sok emojit és a kész sablon hangvételét.
- A meglévő design tokenek és tipográfia használata; a márka a Fountainbridge, a termék a FountainTrade.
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
