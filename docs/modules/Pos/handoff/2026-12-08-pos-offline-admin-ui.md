### 2026-12-08, Claude, POS: eszköz- és ütközéskezelő felület (K5, `feat/pos-offline-admin-ui`)
- Készült: `/app/pos/devices` és `/app/pos/conflicts` Inertia oldalak (`pos/Devices.vue`, `pos/Conflicts.vue`), sidebar menüpontok, hu+en `pos::pos.devices.*` és `pos::pos.conflicts.*`; a `DeviceController` és a `ConflictController` a JSON-ágat változatlanul tartja, a nem JSON kérésre oldalt ad vagy átirányít toast flasht küldve.
- Szerződés: nincs változás (a JSON két additív mezője: `location_name`, `device_name`).
- Kipróbálva: PHP `OfflineAdminPagesTest` és `DeviceApiTest` (19 teszt); Pint, PHPStan, `ft:i18n:check`, `vp check`, `vue-tsc`. Böngészős próba nem történt. Részletek: `details.md` „Eszköz- és ütközéskezelő felület (K5)”, központi napló.
- Következő: K6.
