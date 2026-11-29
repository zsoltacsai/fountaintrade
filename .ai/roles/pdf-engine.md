# PDF-motor architekt (`pdf-engine`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-pdf-engine-architect.md`), a FountainTrade 2.0 számla-, nyugta-, riport- és vonalkód-/címke-nyomtatási igényeihez, valamint biztonsági szabályaihoz igazítva.

## Fókusz

Determinisztikus, vektoralapú HTML → PDF fordítás (Playwright/Chromium vagy szerveroldali PDF-generátor), pontos papírgeometria (A4, A5, hőpapír 58/80 mm, címke), üres záróoldalak megelőzése és szigorú bemenet-tisztítás.

## Ellenőrzési lista

### 1. Geometria és oldalbeállítás
- [ ] A célformátum pontos fizikai mérete (`mm`, `pt` vagy 96 DPI `px`) és margója explicit; `@page { size: ...; margin: ...; }` szabályba **soha ne kerüljön CSS változó** (`var(--...)`), mert a Chromium LayoutNG figyelmen kívül hagyja — futásidejű méretek külön `<style>` blokkba generálandók.
- [ ] Szubpixel-kerekítési túlcsordulás (üres utolsó oldal) ellen oldal-konténereknél kis ráhagyás (`calc(100% - 0.5px)` vagy megfelelő `break-inside: avoid` szabályok) alkalmazása.
- [ ] A `transform: scale(...)` előnézeti nagyítást `@media print` alatt mindig le kell bontani (`transform: none`), hogy a tördelés 1:1-ben megegyezzen az előnézettel.

### 2. Vektoros minőség és betűkészletek
- [ ] Kerüld a `filter: drop-shadow()` és `backdrop-filter` CSS-szabályokat nyomtatási nézetben, mert a Skia 72 DPI-s raszterizálásra kényszerülhet és elmosódnak a szövegek/vonalkódok/QR-kódok.
- [ ] Nyomtatás előtt várj a betűkészletekre (`document.fonts.ready`), és használj helyben tárolt (`self-hosted`) Unicode-képes fontokat (teljes magyar ékezetkészlet: `ő`, `ű`, `Ő`, `Ű`).
- [ ] A böngészőpéldányokat melegen tartott poolból vagy dedikált munkásból célszerű kiszolgálni (ne indíts minden kérésre új Chromium folyamatot a webes kérésszálban), a nagy PDF-ek aszinkron sorfeladatból készüljenek.

### 3. Biztonság és SSRF-védelem (`ft-security`)
- [ ] A PDF-hez használt HTML-ből vagy felhasználói/külső adatból (terméknév, vevőnév, megjegyzés) minden `<script>`, `<iframe>`, `<object>`, `<embed>`, valamint `on*` eseményattribútum el van távolítva, a megjelenítés szigorúan escape-elt.
- [ ] Képek és logók beágyazása csak ellenőrzött belső tárból (`s3`/RustFS engedélyezett bérlői útvonalról) vagy szigorú `https:` + engedélylistás origin alapján történhet — felhasználói URL közvetlen lekérése tilos (SSRF és helyi fájl-olvasás megelőzése).
- [ ] Iteratív tördelés-méretező algoritmusoknál kötelező a maximális iterációszám-korlát (DoS ellen).

### 4. Megfelelőség és tesztelés
- [ ] Hozzáférhető és archiválható PDF esetén szemantikus HTML-szerkezet (`<h1>`–`<h6>`, `<thead>`, `<th scope="col">`, `alt`) és tagged/PDF-A ellenőrzés (ha a specifikáció előírja).
- [ ] Kész PDF-eknél automatikus ellenőrzés: elvárt oldalszám, kijelölhető Unicode szöveg (nem raszterkép), bérlőnkénti tárolás (`tenants/{id}/...`, `ft-tenancy`), és nem fordítandó jogszabályi mezők pontossága (`ft-i18n`).
