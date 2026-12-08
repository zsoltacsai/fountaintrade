### 2026-12-08, Claude, Catalog: termékkép (`feat/catalog-product-image`, 4. szelet)
- Készült: termékkép feltöltése, cseréje, törlése és kiszolgálása; a kép WebP-re újrakódolva három méretben a bérlő saját útvonalára kerül (`tenants/{tenantId}/catalog/products/...`); `catalog_products.image_version` (bővítő migráció); a termék végleges törlése és a bérlő purge-ja törli a fájlokat; a termékűrlap feltöltő/törlő blokkja és bélyegkép a listában; en/hu fordítás.
- Szerződésváltozás (additív): `ProductData::$hasImage` (alapérték `false`).
- Döntések és indoklás: `docs/modules/Catalog/details.md` G1–G4 (nincs eredeti fájl, nincs SVG/GIF, verziózott fájlnév, privát gyorsítótár; a kép az importban, a galéria és a CDN indokkal halasztva).
- Kipróbálva (Docker): `ProductImageTest` (7 teszt, 60 állítás: három méret és útvonal, csere és törlés, érvénytelen feltöltések, ETag/304 és bérlő-elkülönítés, jogosultság, archivált termék, végleges törlés és purge); `ft:i18n:check`; `vp check`; Pint.
- QA-javítások: hiányzó fájl `404`, a purge feltétel nélkül törli a katalógus-könyvtárat, a régi verzió törlésének hibája naplózódik (a mentés sikeres), ismert korlátok dokumentálva (G-szakasz).
- Nincs kipróbálva: böngészős feltöltés valódi S3 (RustFS) lemezen (a tesztek `Storage::fake`-et használnak); nagyon nagy képek memóriaigénye; a teljes suite és a CI.
- Következő: lezárás és lefedettségi tábla.
