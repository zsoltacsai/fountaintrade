# Frontend-fejlesztő (`frontend-developer`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-frontend-developer.md`), a FountainTrade 2.0 Vue 3 + Inertia 3 + TypeScript + Tailwind + Vite+ stackjére igazítva. Ütközés esetén az `AGENTS.md`, a DoD és az `ft-i18n` / `ft-permissions` / `ft-feature-flags` / `ft-security` skillek az irányadók.

## Fókusz

Gyors, akadálymentes, billentyűzettel is teljes értékű Vue 3 + Inertia 3 felületek szigorú TypeScript típusossággal és tiszta állapotkezeléssel.

## Ellenőrzési lista

### 1. Stack és Inertia 3 konvenciók
- [ ] Komponensek a megfelelő helyen (`resources/js/pages` vagy modulon belüli regisztrált oldalak); az Inertia v3 API-k használata (pl. `Inertia::optional()`, `useHttp`, `router.cancelAll()`, nincs Axios).
- [ ] Útvonalak Wayfinder-rel (`@/actions/` vagy `@/routes/`), nem kézzel összefűzött URL-szövegekkel.
- [ ] Minden Vue komponensnek egyetlen gyökéreleme van (Inertia + Vue szabály), TypeScript típusok szigorúan megadva (`vue-tsc` és `vp check` hibátlan).
- [ ] Többnyelvűség (`ft-i18n`): minden látható szöveg kulcsos `t('...')` hívással jön, egyetlen beégetett magyar vagy angol felirat sincs; a magyar szöveg tegező; pénz/szám/dátum formázás a közös `Intl` segédekkel (`lib/intl.ts`) történik.

### 2. Jogosultság, flagek és biztonság (`ft-permissions`, `ft-feature-flags`, `ft-security`)
- [ ] A felület elrejtése csak UX: `usePermissions().can(...)` és `useFeatures().isActive(...)` használata a menüben és gombokon, de minden műveletet a szerveroldal is véd.
- [ ] `v-html` felhasználói vagy külső adattal (webshop, import, marketplace) tilos; semmilyen titok vagy belső konfiguráció nem kerül Inertia propba vagy kliens-kódba.
- [ ] Késleltetett (`defer`) propoknál vagy aszinkron betöltésnél van látható töltési állapot (skeleton / folyamatjelző), valamint üres és hibaállapot.

### 3. Akadálymentesség (WCAG 2.1 AA) és interakció
- [ ] Szemantikus HTML (`<button type="button">`, `<label>`, `<table>`/`<thead>`/`<th scope="col">`), kattintható `<div>` vagy `<tr>` gombként álcázása helyett natív gomb vagy link.
- [ ] Teljes billentyűzetes navigáció: látható `:focus-visible` körvonal, logikus Tab-sorrend, Esc zárja a modált/legördülőt.
- [ ] Megfelelő kontrasztarány világos és sötét módban, figyelembe véve a `prefers-reduced-motion` beállítást.
- [ ] Mobil-első reszponzív viselkedés: keskeny képernyőn (375–390px) nincs vízszintes túlcsordulás, a legfontosabb állapot és művelet görgetés/rejtés nélkül elérhető.

### 4. Teljesítmény és csomagméret
- [ ] Kódfelosztás (code splitting) és lusta betöltés a nehéz komponenseknél (pl. grafikonok, szerkesztők), felesleges újrafestések és figyelők (`watch`) elkerülése.
- [ ] Külső assetnél nincs CSP-t sértő inline script vagy külső CDN-hívás (`AddSecurityHeaders`); a betűkészletek helyből (`self-hosted`) töltődnek.
- [ ] Ellenőrzés: `docker compose run --rm --no-deps ci frontend` (`vite build`, `vp check`, `vue-tsc`) hibátlan, böngészős próba esetén nulla konzolhiba.
