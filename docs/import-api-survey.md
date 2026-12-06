# Import: külső API-k felmérése (I7)

Állapot: **csak felmérés, nincs megvalósítás** (2026-12-06). Az `docs/import-module-design.md` 3.3 és 3.4 pontja (I7 szelet) szerint a közvetlen API-áthozatal csak programonkénti ellenőrzés után készülhet el, a 2.1 után. Ez a dokumentum az ellenőrzés kiindulópontja: mit tudunk, mit nem, és mi kell a döntéshez.

**Jelölések:** a „forrásban látott” állítás a megnevezett nyilvános oldalon szerepelt; a „nem igazolt” állítást a megvalósítás előtt a hivatalos dokumentációból vagy tesztfiókkal ellenőrizni kell. Éles bérlői adat vagy kulcs nem kellett és nem került be.

## 1. Mit akarunk megtudni programonként

| Kérdés | Miért kell |
|---|---|
| Van-e olvasó végpont az ügyfelekre (partner), a termékekre, a készletre | e nélkül az API nem helyettesíti a fájlt |
| Hitelesítés (kulcs, OAuth), és ki adhatja ki a bérlő oldalán | titokkezelés, a bérlő beleegyezése |
| Lapozás, korlát, sebességkorlát | a sorfeladat időzítése, a throttle értékek változatlanok |
| Mezőlista a fájl-profilokhoz képest | a `RowSource` leképezése a meglévő célpont-mezőkre |
| Szolgáltatási feltétel: szabad-e adatot kivinni, díj, csomagkorlát | jogi kockázat |
| Adatvédelem: személyes adat átvitele, adatfeldolgozói viszony | `docs/legal-todo.md` |

## 2. Programok

### 2.1 Billingo (API v3)

| Téma | Állapot |
|---|---|
| Van API v3 | a repó terve is így hivatkozza (`docs/fountaintrade-plan.md`: Billingo API v3, API-kulcs) |
| Partner- és terméklista | forrásban látott: a közösségi SDK-k (PHP, Python, Java) `PartnerApi` és `ProductApi` osztályai listázó műveletet tartalmaznak (`GET /partners`, `GET /products`); a hivatalos leírás nincs ellenőrizve |
| Hitelesítés | forrásban látott: API-kulcs az `X-API-KEY` fejlécben; ki generálhatja, és milyen csomagban, nem igazolt |
| Lapozás | nem igazolt: egy SDK-ban oldalszám és oldalméret paraméter szerepel (alapérték 25), de a partner- és termék végpontra nem erősítettük meg |
| Sebességkorlát | forrásban látott: az SDK-dokumentáció 429 választ és `X-RateLimit-Limit`, `Retry-After` fejlécet említ; a pontos érték nem igazolt |
| Készlet | nem igazolt, valószínűleg nincs készletkezelés |
| Már használjuk | az `InvoicingBillingo` modul a számlakibocsátáshoz használja; ugyanaz a bérlői kulcs kiolvasásra is használható-e, és elég-e a kulcs jogosultsága, nem igazolt |

Következtetés: **ígéretes** ügyfél- és terméktörzsre, mert a bérlőnek már lehet kulcsa; a megvalósítás előtt a hivatalos dokumentáció és egy tesztfiók kell.

### 2.2 Számlázz.hu (Számla Agent)

| Téma | Állapot |
|---|---|
| API | Számla Agent, XML alapú, a repó `InvoicingSzamlazz` modulja használja a kibocsátáshoz |
| Hitelesítés | forrásban látott: a Számla Agent kulcs (42 karakter) a kérés `beallitasok` részében |
| Lekérdezés | forrásban látott: számla-lekérdezési XML (számlák és számlaadatok) létezik; **partner- vagy terméklista végpontot nem találtunk**, ezért az állítás: „nincs közvetlen törzsadat-export, nem igazolt” |
| Következtetés | a számlákból származtatható ügyfél- és tételadat (kinyerés a kiállított számlák tételeiből) pontatlan és hiányos lenne; az ügyfél- és termék-törzs átvétele **marad a fájlos importnál** (Számlázz.hu exportfájl + profil, minta a tulajdonostól), amíg a hivatalos dokumentáció mást nem mutat |
| Sebességkorlát, díj | nem igazolt |

### 2.3 Az eddig profillal vagy fájllal tervezett többi program

| Program | API-állapot |
|---|---|
| JutaSoft, Axel Pro | nincs ismert nyilvános API; a fájlos profil a megoldás (I4, kész) |
| Kulcs-Soft, Novitax, eKalmár, Infocentrum, InnVoice, Native Számlázó | nem vizsgált; a tulajdonos által szerzett mintafájl hiányában profil sem készül (D18) |
| WooCommerce | nem importforrás ebben a modulban; a rendelés- és termékszinkron a Channels modul feladata |

## 3. Architektúra-következmények

- A motor `RowSource` szerződése (`docs/import-module-design.md` 4. pont) már cserélhető sorforrást ad; az API-forrás új `RowSource` megvalósítás lenne, a célpontok és a visszavonás (I5) változtatás nélkül működnének.
- Egy API-forrás **bérlői titkot** (kulcsot) igényel: a bérlő beállításaiban titkosítva (`encrypted` cast), sosem naplóba vagy válaszba (`ft-security`). A meglévő Invoicing providerkulcs újrahasznosítása modulhatár-kérdés: csak a `Contracts` felületen át, tehát az Invoicing providernek olvasó szerződést kellene kapnia (Architekt).
- A hívás sorfeladatban fut, `Http::timeout` és `connectTimeout` korláttal, `allow_redirects = false`, újrapróbálás csak hálózati hibára és 5xx-re; a lapozás szakaszos, a sorok az átmeneti tárolóba kerülnek (a feltöltött fájl helyett), így az előnézet, a próbaimport és a visszavonás változatlan.
- Külön feature flag (`import.api`), alapból ki; a külső rendszer **tesztmódban** marad, amíg a tesztfiókos igazolás nincs meg (production-first, terv 26. pont).
- Nem NAV-hívás; a NAV-adatszolgáltatás ettől független.

## 4. Nyitott döntések a tulajdonosnak

1. Melyik programból kérik a legtöbben az áthozatalt (Billingo vagy Számlázz.hu)? Ez dönti el a sorrendet.
2. Kap-e a Billingo bérlő olvasó kulcsot, és megengedi-e a szolgáltatási feltétel az adatok kivitelét? (Tesztfiók kell.)
3. Elfogadható-e a Számlázz.hu esetében a fájlos út (a törzsadat-export hiánya miatt)?
4. Az Invoicing provider kulcsának Import általi használatához kell-e külön hozzájárulás a bérlőtől (felület, audit)?

## 5. Ellenőrzési terv (megvalósítás előtt)

1. A Billingo hivatalos API-dokumentációja: `partners`, `products` végpontok, mezők, lapozás, korlátok, hibakódok.
2. A Számlázz.hu Számla Agent hivatalos dokumentációja: van-e partner- vagy terméklekérdezés.
3. Tesztfiók mindkét szolgáltatónál, a kimenet összevetése a fájlos profilokkal.
4. A díj- és szolgáltatási feltételek jogi átnézése (`docs/legal-todo.md`).
5. Csak ezután szelet-terv (szerződés-igény, `RowSource`, flag, tesztek), becsléssel.

## 6. Források (nem hivatalos, tájékoztató jellegű)

- [Billingo SDK (kiuka)](https://github.com/kiuka/billingo-sdk), [Billingo Python kliens, PartnerApi](https://github.com/client-api/billingo-python/blob/main/docs/PartnerApi.md), [ProductApi](https://github.com/client-api/billingo-python/blob/main/docs/ProductApi.md)
- [Számla Agent áttekintés](https://docs.szamlazz.hu/agent/), [Számla Agent lekérdezés (válasz)](https://docs.szamlazz.hu/agent/querying_xml/response), [Agent-kulcs kezelése](https://tudastar.szamlazz.hu/en/gyik/how-do-i-create-and-manage-a-sz%C3%A1mla-agent-api-key)
