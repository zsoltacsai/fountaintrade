### 2026-12-08, Claude, POS: kassza terminál PWA (K4, `feat/pos-pwa-terminal`)
- Készült: `GET /api/v1/pos/catalog`, `/pos-terminal` héj, manifest és service worker (`TerminalAssets`), külön Vue 3 terminál (párosítás, kereső, kosár, készpénz/kártya, nyugta QR-ral, IndexedDB-sor, FIFO szinkron, offline visszárú, 12 órás kliens-zár, csilingelés), hu+en `pos::terminal.*`.
- Szerződés: a Catalog `ProductCatalog::changedSince` és `ProductData::$updatedAt` additív bővítése; új felület `GET /api/v1/pos/catalog`.
- Kipróbálva: PHP `TerminalCatalogApiTest`, `TerminalShellTest`; `npm run test:js` 44 teszt; Pint, PHPStan, `vp check`, `vue-tsc`, `npm run build`. Böngészős próba nem történt. Részletek: `details.md` „Kassza terminál (PWA, K4)”, központi napló.
- Következő: K5.
