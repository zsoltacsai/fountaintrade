### 2026-12-13, Claude, C1c: felület-váz

Áttekintő és súgó oldal (`app/channels`), jogosultságok (`channels.connections.view|manage`, `settings.manage`, `links.manage`, `sync.view|manage`, `orders.view|approve`), fordítás, `ft-channel-connector` skill. Csomag nélkül 403 (Core middleware), flag nélkül 404. A kapcsolatok listája még üres (C3).

QA-javítás: a mátrixteszt a `docs/permissions.md` csatorna-szakaszát olvassa és minden cellát ellenőriz (a két elérhető útvonalon HTTP-n is), a csomag nélküli 403 a Core konvenciója, a `slices.md` C1c feltétele ennek megfelelően javítva. A másik bérlő erőforrásának elérhetetlensége (tenant-teszt) a C3 elfogadásához jegyezve: C1c-ben még nincs bérlői erőforrás.
