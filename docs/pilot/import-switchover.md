# Import átállási útmutató (pilot bérlő)

Állapot: 2026-12-12. A lap azt írja le, hogyan töltjük be egy pilot bérlő törzsadatait a régi rendszerből az Import modullal, és hogyan használjuk az **átállási áttekintőt és jelentést** (`/app/import/migration`). A leírás az Import modul dokumentációjából ([`../modules/Import/details.md`](../modules/Import/details.md)) készült. **Valódi export-fájllal, valódi pilot bérlőn nincs végigjátszva**: a magyar export-fájlok (Windows-1250 / ISO-8859-2), a 100 000 soros terhelés és a visszavonás böngészős végigjátszása a modul nyitott pontjai. A mintafájlok és az Axel-leképezés a Tulajdonosnál vannak ([`../operations/owner-decisions.md`](../operations/owner-decisions.md) D10).

## 1. Előfeltételek

| Feltétel | Megjegyzés |
|---|---|
| a bérlőnek van csomagja, és az Import elérhető | az Import útvonalai és a menü akkor látszanak, ha legalább egy célpont flagje aktív; csomag nélkül zárt ([`onboarding.md`](onboarding.md) 4–5.) |
| a célpont flagje bekapcsolva a bérlőn | `import.suppliers`, `import.products`, `import.stock`, `import.customers` (és az opcionális minimum készlet: `import.stock_thresholds`); **a visszavonáshoz `import.undo`** is (alapból minden ki) |
| a szerepkör Tulajdonos vagy Vezető | az import futtatása (`import.run`) és a visszavonás (`import.undo`): a Pénztáros és a Könyvelő nem fér hozzá. A célpont saját jogosultsága is kell (például a készlethez `inventory.stock.manage`) |
| a fájlmentés működik | a forrásfájl az alkalmazás-fájl vödörbe kerül (`s3` lemez): `operations/app-storage-runbook.md` (a #209-es PR); a `ft:preflight` `app-files-*` ellenőrzései `OK` |
| a régi rendszer exportja megvan | CSV vagy XLSX/XLS; az Axel Pro és a JutaSoft exporthoz **profil** van (termék- és készlet-célpont) |

Fájlkorlátok: legfeljebb 20 MB, 100 000 sor, 200 oszlop, soronként és cellánként korlátok; a CSV-nél kódolás, elválasztó és fejlécsor a felületen felülbírálható. XLSX/XLS-nél csak az első látható, nem üres lap töltődik be (a lap a hozzárendelésnél váltható), a **képlet nem fut le** (a mentett érték számít), a makró, kép és külső hivatkozás nem töltődik be.

## 2. A sorrend

Az átállási áttekintő a bérlő **látható** célpontjait ebben a sorrendben mutatja, és az első nem kész lépést „következőként” jelöli:

1. **Beszállítók** (`suppliers`): a Beszerzés modul kell hozzá, Start csomagnál nem érhető el.
2. **Termékek** (`products`): a Katalógus mezőire (vonalkód, ár, ÁFA, mértékegység); profil: JutaSoft vagy Axel Pro.
3. **Induló készlet** (`stock`): a készlet a termékekre vár (ezek nélkül a sor nem találja a terméket); a nem létező sorok a készletszintet `Adjustment` mozgással kapják, és a mozgás az `import_run_id`-t viszi.
4. **Vevők** (`customers`).

A sorrend azért fontos, mert a készlet a terméket, a termék a beszállítót és az ÁFA-kulcsot feltételezi. Az áttekintő állapotai a legutóbbi **alkalmazott** futásból jönnek: *kész*, *kész, néhány sor hibás*, *figyelmet kér* (sikertelen, megszakított, részben visszavont vagy elakadt futás), *folyamatban*.

## 3. Egy futás menete

1. **Feltöltés** (`/app/import`): célpont, fájl, profil (ha van). A rendszer ellenőrzi a méretet, a kiterjesztést és a tartalmat (a CSV csak szöveg lehet).
2. **Hozzárendelés:** a fájl oszlopai a célpont mezőihez; a profil javaslatot ad. A leképezés **névvel sablonként menthető** (`import.run`), a sablont a normalizált fejléc-egyezéssel találja meg, így más oszlopsorrendnél is működik; bérlőnként és célpontonként legfeljebb 50.
3. **Ellenőrzés** (`validating` → `validated` vagy `validation_failed`): sorokra bontott hibák, szűrhető és lapozható hibatábla. A **hibák az eredeti sor celláival, `errors.csv`-ként** tölthetők le (`;` elválasztó, UTF-8 BOM, minden cella képletsemlegesítve).
4. **Próbafuttatás (száraz futás)** (`dry_running` → `dry_run_done`): a célpont a változtatásokat tranzakcióban, visszagörgetve futtatja; esemény, audit és adat nem keletkezik. **Minden első betöltésnél kötelező lépésnek tekintjük** (a rendszer nem kényszeríti ki).
5. **Indítás:** csak akkor megy, ha a hozzárendelés és a beállítások az utoljára ellenőrzöttel egyeznek (különben `revalidate_required`: újra kell ellenőrizni). A feldolgozás sorfeladat (200 soros szakaszok), megszakítható; 20 egymás utáni belső hiba után a futás leáll.
6. **Eredmény:** *kész*, *kész, hibás sorokkal*, *sikertelen* vagy *megszakított*. A hibás sorok javítva új futásként tölthetők be; a már lefutott sorokat az újraindítás kihagyja.

Időkorlátok: a nem indított feltöltés **24 óra** után, a befejezett futás forrásfájlja **7 nap** után lejár (a fájl törlődik, az eredmény és a főkönyv marad; a főkönyv 90 napig). Ezért a hibás sorokat és a jelentést a futás után **azonnal** mentsük el.

## 4. Az átállási jelentés (bizonyíték)

- **Hol:** `/app/import/migration` (áttekintő) és `/app/import/migration/report.csv` (letöltés). A Pénztáros és a Könyvelő nem fér hozzá; csak a saját, látható célpontok szerepelnek.
- **Tartalma:** minden lépés állapota és számlálói (UTF-8 BOM-os, `;` elválasztós CSV). A jelentés **fájlnevet és cellaértéket nem tartalmaz**, ezért adatvédelmi szempontból biztonságosan megőrizhető.
- **Használata:** (1) az **átállási döntés előtt** (a próbanap végén) minden lépés „kész” vagy a hibás sorok indokolt listája; (2) a jelentést a pilot jegyzőkönyvéhez mentjük (dátum, ki, melyik futás); (3) az átállás **után** újra letöltjük, és a két jelentést összevetjük (a számlálók nem változhatnak váratlanul).
- **Mit nem bizonyít:** az adatok **tartalmi** helyességét; azt a bérlő a saját mintavételes ellenőrzésével (például 20 véletlen termék ára, ÁFA-ja, készlete a régi rendszerrel) igazolja.

## 5. Gyakori hibák és teendők

| Tünet | Valószínű ok | Teendő |
|---|---|---|
| a menüben nincs Import, vagy az útvonal 404 | a célpont flagje ki, vagy csomag/jogosultság hiányzik | a flag bekapcsolása a bérlőn, szerep és csomag ellenőrzése ([`onboarding.md`](onboarding.md) 4–5.) |
| ékezetek hibásak az előnézetben | a CSV kódolása nem egyezik (Windows-1250 vagy ISO-8859-2 és UTF-8 keveredik) | a kódolás felülbírálata a felületen; ha így sem jó, a fájl mentése UTF-8-ként a régi rendszerben |
| a vonalkód vagy cikkszám elején hiányoznak a nullák | az Excel számként mentette; 11–14 jegyű szám cellánál a rendszer `possible_lost_leading_zeros` figyelmeztetést ad | a régi exportban az oszlop szövegként; ha a fájl már elveszítette a nullákat, a javítás a forrásban történik |
| minden sor hibás egy mezőnél | rossz hozzárendelés vagy hiányzó kötelező mező (például ismeretlen ÁFA-kulcs vagy mértékegység) | a hibatábla kódja alapján a leképezés javítása, újra ellenőrzés |
| `revalidate_required` | az ellenőrzés óta a hozzárendelés vagy a beállítás megváltozott | újra ellenőrzés, majd indítás |
| a futás „elakadt” vagy nem halad | a sorfeladat-feldolgozó nem fut | az üzemeltetőnek jelezni: sor- és worker-állapot a [`../operations/routine.md`](../operations/routine.md) szerint |
| a készlet-sor nem találja a terméket | a termékek még nincsenek betöltve, vagy a cikkszám/vonalkód eltér | a termék-betöltés befejezése, a kulcsoszlop egyeztetése |
| a feltöltött fájl eltűnt | a forrásfájl 7 nap (nem indított: 24 óra) után törlődik | új feltöltés |

## 6. Visszavonás

- **Feltétel:** `import.undo` flag a bérlőn és jogosultság (Tulajdonos, Vezető); a futás állapota *kész*, *kész, hibás sorokkal*, *sikertelen*, *megszakított* vagy *részben visszavont*; a futástól számított **14 napon belül**, ha van még visszavonható változás.
- **Mit vonhat vissza:** csak a futás által létrehozott vagy módosított rekordokat, **ha azóta nem változtak** (ujjlenyomat) és nem hivatkozik rájuk semmi (például eladás). Ami változott vagy hivatkozott, azt kihagyja (ha minden sor kimarad, az állapot *részben visszavont*, nem *visszavont*). Készletnél ellenmozgás készül.
- **Tanács:** az első éles betöltést **a visszavonási ablakon belül, a hibás soroktól mentesen** zárjuk le, és ne végezzünk rá építő üzleti műveletet (eladás, bevételezés), amíg a jelentés nincs elfogadva: minden hivatkozott rekord a visszavonásból kimarad.
- **Ellenőrizendő:** a visszavonás böngészős végigjátszása és a nagy futás (10 000+ változás) időmérése nem történt meg ([`../modules/Import/details.md`](../modules/Import/details.md)); az `import.undo` bekapcsolása a pilot-telepítés lépése.

## 7. Amit az Import még nem tud (az ügyfélnek előre jelezni)

1. **Nyitó számlák és ügyfélegyenlegek**: nincs célmodell (sem a Vevők, sem a Számlázás, sem a Kassza nem tárol egyenleget vagy kintlévőséget), ezért **nem importálhatók**; a régi rendszerben kell kezelni, vagy kézzel rögzíteni, amíg a modell el nem készül.
2. **Minimum készlet** (a terv 19. pontja): az Inventory táblája megvan, de a külön célpont és flag még nincs; kézzel kell felvinni.
3. **Axel `Csoport` → kategória leképezés** és az `AJT` / `KAH` ÁFA-jelölés: Tulajdonosi döntésre vár (D10), a mintafájlokkal együtt; addig a kategória és az ÁFA a betöltés után kézzel javítandó.
4. **Cikk–beszállító kapcsolat és LOT** az induló készletben: halasztott (nincs modell, illetve forrásoszlop).
