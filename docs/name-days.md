# Névnapok

A dashboard „Mai névnap” widgetje a `modules/Core/resources/name-days/hu.php` fájlból dolgozik: `hónap-nap` (`MM-DD`) kulcs, a naphoz tartozó keresztnevek listája. A betöltést és a nyelvi szűrést a `Contracts\Calendar\NameDays` szerződés és a `Calendar\HungarianNameDays` osztály végzi; a widget csak magyar nyelvnél jelenik meg.

## Adatforrás és licenc

- Forrás: [froccsos/nevnapok-json](https://github.com/froccsos/nevnapok-json), MIT licenc.
- A forráslistát a szerző a [Magyar Elektronikus Könyvtár névnap-oldaláról](https://mek.oszk.hu/00000/00056/html/196.htm) dolgozta fel.
- Az eredeti MIT szerzői jogi nyilatkozat a forrás adatból származó részekre vonatkozik; a fájl fejléce hivatkozik a forrásra és a licencre.
- A lista **tényeket** tartalmaz (dátum–név párok), ezért a projektben adatként, nem kódként kezeljük.

## Tartalom

- 365 nap (a szökőnap, `02-29`, szándékosan üres – a magyar naptárban nincs hozzá névnap).
- `12-08` üres: a forrásban a fő névnap helyén üres név szerepel (a december 8-hoz tartozó Mária hiányzik). A hiányt nem találtuk ki, a tulajdonos ellenőrzése és pótlása nyitott feladat.
- Csak a **fő** névnapok szerepelnek; a forrás „other” listája (ritka, alternatív nevek) nincs átvéve, hogy a widget ne legyen zajos.
- A nevek helyesírását a forrás adja; a tulajdonos ellenőrzése nyitott feladat.

## Frissítés

1. Töltsd le a forrás `nevnapok.json` fájlját.
2. Állítsd elő belőle a `hu.php` tömböt: kulcs `MM-DD`, érték a `main` lista.
3. Ellenőrizd a diffet (új vagy eltűnt napok, elírt nevek), és futtasd a `HungarianNameDaysTest`-et.
4. Új adatforrás esetén a licencet és a hivatkozást itt és a fájl fejlécében is frissíteni kell.
