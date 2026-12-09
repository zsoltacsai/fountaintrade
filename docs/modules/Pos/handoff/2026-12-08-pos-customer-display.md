### 2026-12-08, Claude, POS: vevőkijelző (K6, `feat/pos-customer-display`)
- Készült: `pos.customer-display` flag; `/pos-terminal/display` oldal (`DisplayApp.vue`) `BroadcastChannel`-en (második képernyő) és párosított tabletként a szerveren át (`DisplayRelay`, cache-alapú, nincs migráció); `DisplayApiController`, `AuthenticatePosDisplay`, `PublishDisplayRequest`, `PairDisplayRequest`; terminál-oldali `useDisplayPublisher`, hu+en `pos::terminal.display.*`.
- Szerződés: új HTTP-felület (`pos/display/*`) és `settings.customer_display` a katalógusban; Contracts nem változott.
- Kipróbálva: PHP `DisplayApiTest`, vitest `display.test.ts`; Pint, PHPStan, `vp check`, `vue-tsc`. Böngészős próba nem történt. Részletek: `details.md` „Vevőkijelző (K6)”, központi napló.
- Következő: K7.
