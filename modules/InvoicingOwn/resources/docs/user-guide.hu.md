---
version: 1.0.4
features:
  - invoicing.own.show
  - invoicing.own.activate
  - invoicing.own.deactivate
  - invoicing.own.series.store
  - invoicing.own.series.close
  - invoicing.own.branding.update
  - invoicing.own.branding.logo.store
  - invoicing.own.branding.logo.destroy
  - invoicing.own.branding.logo.show
  - invoicing.own.preview
  - invoicing.own.guide.download
  - invoicing.own.exports.index
  - invoicing.own.exports.store
  - invoicing.own.exports.show
  - invoicing.own.exports.download
  - invoicing.own.reports.retry
---

# Vendolum Számlázó – felhasználói dokumentáció

Verzió: 1.0.0. Ez a dokumentum a saját számlázó (a Vendolum beépített számlázó programja) minden funkcióját leírja. A számlázó csak a lent felsorolt funkciókat hajtja végre. A dokumentum nem jogi vagy könyvelői tanács: a számlázás szabályainak betartása az Ön felelőssége, a kötelező szövegek és a számozás megfelelősége a jogi és könyvelői jóváhagyásra vár.

## 1. Állapot megtekintése (`invoicing.own.show`)

A saját számlázó beállítási oldala megmutatja, hogy a számlázó be van-e kapcsolva a cégnél, melyik országprofil érvényes, mely számlatömbök vannak nyitva, és hogy az adóhatósági adatszolgáltatás elérhető-e.

## 2. Bekapcsolás és kikapcsolás (`invoicing.own.activate`, `invoicing.own.deactivate`)

- A bekapcsolást csak a cég tulajdonosa végezheti, jelszava megerősítésével.
- Bekapcsoláskor el kell fogadni a nyilatkozatokat (adóalanyiság, az online számlázási regisztráció megléte, a megőrzés a cég felelőssége, a vevő beleegyezése az elektronikus számlához).
- A rendszer rögzíti a bekapcsolás időpontját, a nyilatkozatok verzióját, a számlázó program nevét, azonosítóját és verzióját, valamint a cég adószámát.
- A kikapcsolás után új bizonylat nem állítható ki; a már kiállított bizonylatok és exportjuk megmaradnak.

## 3. Számlatömb (`invoicing.own.series.store`, `invoicing.own.series.close`)

- A számlatömb előtagot, mintát és évet határoz meg; a sorszám hézagmentesen növekszik.
- Egyszerre egy nyitott számlatömb lehet. A lezárt számlatömb nem nyitható újra.
- A számozási minta könyvelői megerősítéséig éles használatban a számlatömb nyitása tiltott.

## 4. Arculat (`invoicing.own.branding.update`, `invoicing.own.branding.logo.store`, `invoicing.own.branding.logo.destroy`, `invoicing.own.branding.logo.show`)

- A számla láblécszövege és az alapértelmezett megjelenés (elektronikus vagy papír) állítható.
- PNG vagy JPEG logó tölthető fel; a rendszer méretre alakítja és ellenőrzi. A logó törölhető és megtekinthető.

## 5. Piszkozat előnézete (`invoicing.own.preview`)

Piszkozat számla PDF-előnézete kiállítás előtt. Az előnézet nem bizonylat, nem kap sorszámot.

## 6. Kiállítás, módosítás, sztornó

A bizonylat kiállítása a számlák felületén történik. A kiállított bizonylat változtathatatlan; a javítás módosító vagy sztornó bizonylattal történik, amely új sorszámot kap és az eredetire hivatkozik. Sztornózott számla nem módosítható, a sztornó nem sztornózható. Kiállításkor a rendszer elkészíti a számla PDF-jét és tárolja annak lenyomatát.

## 7. Adóhatósági adatszolgáltatás

Magyar profil esetén a kiállított bizonylatokról a számlázó adatot szolgáltat a NAV Online Számla rendszerének. Az állapot a számla oldalán látszik. A beküldés csak akkor fut, ha a NAV technikai felhasználó adatai meg vannak adva.

Ha a NAV elutasította az adatszolgáltatást, vagy a beküldés a technikai felhasználó hibája miatt felfüggesztve áll, a számlalistán a **Bejelentés újraküldése** gombbal (`invoicing.own.reports.retry`) újra elindíthatod, ha van számlakiállítási jogosultságod. Soronként legfeljebb ötször, kétszer is legalább öt perc különbséggel; előtte javítsd az okot (például a NAV-kulcsokat). Ha egy sztornó vagy módosító számla elutasított eredeti számlára vár, a rendszer nem tiltja le a kiállítást, hanem értesít; előbb az eredeti számla bejelentését kell újraindítani. A kiállított bizonylatok bejelentése, állapota és exportja akkor is működik, ha a csomagod vagy a számlázó kapcsolója közben megszűnt; csak új számla nem állítható ki.

Amerikai profil esetén a számlázó bizonylatot készít, adóhatósági bejelentés nem történik, és a rendszer nem állapítja meg, hogy terheli-e adó az ügyletet: az adó nevét és mértékét soronként te adod meg, a számla mértékenként összesíti az adót. Az adókötelezettségek megállapítása és teljesítése a te feladatod. Ezt a közlést a beállítási oldalon, az aktiválás előtt is látod.

Brit profil esetén a számlázó szintén csak bizonylatot készít: nincs bejelentés a HMRC felé, a rendszer nem állapítja meg, hogy terheli-e áfa (VAT) az ügyletet, és nem tölti ki az áfa-mértéket. Az áfa nevét és mértékét soronként te adod meg, a számla mértékenként összesíti az áfát; áfa felszámításához az eladó áfa-azonosítója (VAT-szám) kötelező. Az adókötelezettségek, az áfabevallásokat is beleértve, a te feladatod. A közlést a beállítási oldalon az aktiválás előtt is látod.

## 8. Letölthető dokumentáció (`invoicing.own.guide.download`)

Ez a dokumentum verziózva letölthető; a verzió a fájl nevében és az első sorban szerepel.

## 9. Exportok

Az exportok a háttérben készülnek, a kész fájl 7 napig tölthető le, utána automatikusan törlődik; a kérés és a letöltés naplózott.

- **Exportok listája** (`invoicing.own.exports.index`) és **állapota** (`invoicing.own.exports.show`): a legutóbbi exportok és a folyamatban lévő export állapota.
- **Kérés** (`invoicing.own.exports.store`): két típus van.
  - *Adóhatósági ellenőrzési adatszolgáltatás* (jogosultság: adatszolgáltatás megtekintése): a kiállított bizonylatok XML-jei egy ZIP-fájlban, dátumtartomány vagy sorszámtartomány szerint (a határok benne vannak a tartományban). Magánszemély vevő neve és címe az exportban alapból szerepel; az export indításakor a „Magánszemély vevők nevét és címét is tartalmazza” kapcsolóval kikapcsolható. A formátum az online adatszolgáltatás sémája szerinti, műszaki javaslat; a végleges formátum megerősítésre vár.
  - *Számla PDF-ek tömeges exportja* (jogosultság: számlák megtekintése): a bizonylatok PDF-jei egy ZIP-fájlban, jegyzékkel (fájlnév, sorszám, típus, dátum, pénznem, bruttó összeg, állapot, SHA-256 lenyomat). A jegyzék lenyomata megegyezik a bizonylathoz tárolt lenyomattal; eltérés esetén a fájl nem kerül a csomagba, és a jegyzék ezt jelzi.
- **Letöltés** (`invoicing.own.exports.download`): csak a cég saját, kész, le nem járt exportja tölthető le; más cég exportja nem létezik a felhasználó számára.
- Egyszerre típusonként egy export készülhet.

## 10. Amit a számlázó nem tesz

A számlázó nem ad jogi vagy adótanácsot, nem őrzi meg helyettünk a bizonylatokat a törvényi határidőn túl, és a nem dokumentált funkciókat nem hajtja végre.
