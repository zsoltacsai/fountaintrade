# Harmadik féltől származó adatok

## Irányítószám → település (Magyarország)

- **Fájl:** `resources/js/data/postal-codes/HU.json` (3046 irányítószám, 3571 sorból; a 335 többtelepülésű kódnál minden település szerepel).
- **Forrás:** GeoNames postal codes, `https://download.geonames.org/export/zip/HU.zip` (letöltve: 2026-12-16). Az adat „as is”, garancia nélkül érkezik (lásd a letöltött `readme.txt`); a Magyar Posta hivatalos táblázatával nem vetettük össze.
- **Licenc:** Creative Commons Attribution 4.0 (CC BY 4.0). Feltétel: a GeoNames feltüntetése. Ennek eleget teszünk: az irányítószám mező alatt a felületen megjelenik a „Településnevek: GeoNames, CC BY 4.0.” szöveg, a JSON `source` és `license` mezője és ez a leírás is megnevezi. A szolgáltatás futásidőben nem hív külső rendszert: az adat a frontend csomag része (lustán betöltött modul, csak az érintett űrlapon).
- **Pontosság:** a forrás „as is”, nem teljes (nem minden kiadott irányítószám szerepel benne, a budapesti kerületek nevét nem tartalmazza: `Budapest`). Hiányzó vagy ismeretlen kódnál a város kézzel írható; a kitöltés javaslat, nem ellenőrzés.
- **Frissítés:** `node scripts/build-postal-codes.mjs <HU.txt> HU resources/js/data/postal-codes/HU.json` (a `HU.txt` a letöltött archívumban van). Más ország adata ugyanígy kerülhet be: új JSON a `resources/js/data/postal-codes/` alá, és egy sor a `resources/js/lib/postalCodes.ts` `loaders` és `patterns` listájába.
