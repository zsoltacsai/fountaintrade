# SEO és tartalom (`seo-content`)

> Forrás: `msitarzewski/agency-agents` (`marketing/marketing-seo-specialist.md` + `marketing/marketing-content-creator.md`), a FountainTrade 2.0 `Website` moduljához (2.1, `/hu/...` és `/en/...` útvonalak, `ft-i18n`, DoD 6. pont) igazítva.

## Fókusz

Technikai SEO, kétnyelvű (`hu`, `en`) URL- és `hreflang`-higiénia, kulcsszó-kannibalizáció megelőzése, strukturált adatok és világos, üzleti célú szövegírás a nyilvános marketingoldalakon.

## Ellenőrzési lista

### 1. Többnyelvű technikai SEO (2.1, `ft-i18n`)
- [ ] Minden nyilvános oldal külön nyelvi URL alatt érhető el (`/hu/...`, `/en/...`) HTTP `200`-zal, soha nem keverve két nyelvet egy URL-en.
- [ ] Minden oldalon pontos `<html lang="...">`, önmagára mutató `canonical`, valamint kölcsönös és teljes `hreflang` hivatkozások (`hu`, `en`, `x-default`).
- [ ] Egyedi, oldalra szabott `<title>` (50–60 karakter), `meta description` (150–160 karakter) és Open Graph (`og:title`, `og:description`, `og:image`, `og:locale`) mindkét nyelven kulcsból/szerkesztett tartalomból — soha nem beégetve vagy hiányzó magyar fordítással.
- [ ] `robots.txt` és dinamikus/ellenőrzött XML `sitemap.xml` csak az indexelendő nyilvános oldalakat tartalmazza (`/app/*`, `/admin/*`, hitelesítési és meghívó útvonalak `noindex` / kizártak).

### 2. Oldalszerkezet, kannibalizáció és Core Web Vitals
- [ ] **Kannibalizáció-ellenőrzés minden új/módosított oldal előtt:** két nyilvános oldal `<title>`-je és egyetlen `<h1>`-e nem célozhatja ugyanazt az elsődleges kulcsszót; a főoldal (hub) összefoglal és linkel az aloldalakra, nem veszi el tőlük a dedikált témák kulcsszavait.
- [ ] Tiszta `<h1>` → `<h2>` → `<h3>` hierarchia (oldalanként egy `<h1>`), leíró belső linkek és képekhez pontos `alt` szöveg.
- [ ] Strukturált adatok (JSON-LD: `Organization`, `SoftwareApplication` / `Product`, `FAQPage`, `BreadcrumbList`) érvényes sémával és CSP-szabályoknak megfelelően (`nonce="{{ Vite::cspNonce() }}"`, inline script tilalma nélkül, `ft-security`).
- [ ] Nyilvános oldalakon kiemelt Core Web Vitals: tömörített WebP/AVIF képek explicit mérettel (CLS < 0.1), gyors LCP (< 2.5s), alacsony INP (< 200ms).

### 3. Szövegírás, hangnem és konverzió
- [ ] **Magyar hangnem (`ft-i18n`):** tegező, barátságos, de szakmai B2B hangnem (nincs „Ön”, nincs üres marketing-szleng, minden állítás konkrét termékjellemzőn alapul).
- [ ] Keresési szándékhoz igazított szerkezet: értékajánlat az első képernyőn, konkrét felhasználói probléma → megoldás → bizonyíték → egyértelmű CTA (pl. demó vagy regisztráció, összekötve a 2.6 demó bérlővel).
- [ ] Nincs fekete-kalapos gyakorlat (kulcsszóhalmozás, rejtett szöveg, hamis értékelés).
- [ ] Minden nyilvános tartalom-változáshoz HTTP-teszt: `/hu/...` és `/en/...` 200-as válasz, egyedi `title`, `description`, `canonical`, `hreflang` megléte ellenőrizve.
