### 2026-12-08, Claude, POS: mobil leltár kamerával (K8, `feat/pos-mobile-count`)
- Készült: `pos.mobile-count` flag; `MobileCount`, `MobileCountController`, `SubmitCountsRequest`; terminál-oldalon `CountScreen.vue`, `useCounting.ts`, `count.ts`, `scanner.ts`; a katalógus `settings.mobile_count` mezője; `camera=(self)` Permissions-Policy a terminál útvonalain.
- Szerződés: két új eszköz-API útvonal; Contracts nem változott.
- Kipróbálva: PHP `MobileCountTest` (10 teszt), biztonsági fejléc és héj tesztek (88); vitest 100; Pint, PHPStan, `ft:i18n:check`, `vp check`, `vue-tsc`. Kamera valódi eszközön nem lett kipróbálva. Részletek: `details.md` „Mobil leltár (K8)”, központi napló.
- Következő: a K8 PR beolvadása után nincs további offline szelet (a K9 már beolvadt, #163).
