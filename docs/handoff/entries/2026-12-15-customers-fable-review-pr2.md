### 2026-12-15, Claude, Customers: Fable záró átvizsgálás javítása, PR2 (K2, K4, K5, K6)
- Készült:
  - **K2:** `entitlement:customers` az útvonalcsoportra; a `CustomerDirectory::search()` kikapcsolt modulnál `[]`, a `find()` szándékosan változatlan (az Invoicing adatalanyi export/törlés a modul állapotától függetlenül hívja). Az Import saját kapuja (`TargetAccess`) már kért `hasModule('customers')`-t. A POS-javító szállal egyeztetve: a POS oldalon nincs teendő, vevő nélküli eladás a modulállapottól független, kikapcsolt moduloknál megadott `customer_id` 422 (`unknown_customer`) marad.
  - **K4:** `CustomerTaxNumberRule` (ASCII, kulcs ≤ 32, belföldi cégnél 8-1-2 vagy `HU`+8 számjegy, EU-s cégnél a Core `eu_vat_pattern`); duplikált adószám-kulcsnál a mentés megy, de figyelmeztetéssel (JSON `warnings`, űrlap: warning toast). Az A1 (500-as hiba `ß`-os adószámnál) ezzel megszűnt: a nem ASCII adószám 422. Az import az adószám nélküli módosításnál a változatlan, régi adószámot nem érvényesíti újra.
  - **K5:** szerveroldali lapozás (alapból 50, legfeljebb 100 sor, `pagination` objektum, tartományon kívüli oldal az utolsóra irányít, a mentés/törlés megtartja a keresést és az oldalt), oldalváltó a Vue-oldalon.
  - **K6:** a JSON-szám szöveggé alakul, más nem szöveges érték 422.
- Kipróbálva: lásd a PR leírását (a futások eredménye ott).
- Nincs kipróbálva / döntésre vár: egyedi adószám-index és az ellenőrzőszám-vizsgálat (tulajdonosi döntés); az országelőtag-független kulcsegyeztetés (`HU12345678` és `12345678-2-42` külön kulcs); a B16-os Docker-terhelés miatt a PR2 tesztjei a PR1 beolvadása után futnak le.
- Vevőkorlát (P10h): a Core limitkulcs-listájában nincs vevőlimit; nem új funkció, itt csak feljegyezve (a vevőlétrehozás bérlői zár nélkül fut; ha később vevőlimit kerül a csomagba, a `CustomerWriter::create`-nek a bérlő soron zárolva kell ellenőriznie).
- Következő: PR3 (A2–A8).
