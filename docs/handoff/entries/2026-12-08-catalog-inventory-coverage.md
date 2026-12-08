### 2026-12-08, Claude, Catalog és Inventory: lefedettségi tábla (`feat/catalog-product-image`, zárás)
- Készült: a `docs/modules/Catalog/details.md` és a `docs/modules/Inventory/details.md` végére lefedettségi tábla (tétel, állapot, PR); az elavult „nem készült” és nyitott feladat sorok javítva (kézi termékkorlát, import-visszavonás, kép).
- Halasztva indoklással (a táblákban): ár-validáció bővítése (árrés, Pricing), beszállító a terméken (Purchasing), kép az importban/galéria/CDN, címkesablonok, bővíthető mértékegység-lista; sorozatszám, „úton lévő” átvezetés, tétel a POS/Purchasing folyamatban és az importban, lejárati értesítés (nincs csatorna), valódi párhuzamossági teszt.
- Kipróbálva: csak dokumentáció, kód nem változott; a hivatkozott PR-számok a `git log` alapján ellenőrizve (#42, #43, #45, #96, #99, #110, #138, #143, #149, #150).
- Nincs kipróbálva: a #143, #149 és #150 CI-eredménye (a GitHub számlázási blokk miatt eddig nem futott).
