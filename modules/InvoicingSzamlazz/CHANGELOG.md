# InvoicingSzamlazz – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingSzamlazz/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingSzamlazz`.

## 2.0.1

- Javítva az ÁFA-kulcs megfeleltetés (`reduced_1` = 18%, `reduced_2` = 5%); a nem támogatott műveletek `InvoiceProviderRejected`-et dobnak; a hívások nem követnek átirányítást.

## 2.0.0

- A Számlázz.hu Agent tenant-beállítás kötelező `invoice_prefix` mezőt kapott; az adapter az `A` tesztfiók-előtagot küldi a számla-XML-ben, és a konfigurációs preflight ellenőrzi a legfeljebb öt nagybetűből vagy számból álló formátumot. Az első kézi tesztsegéd nem fájlként küldte az XML-t, ezért az Agent 53-as hibával elutasította; a segéd kijavítása után a teszt sikerült.
- A tesztfiókban kiállított `A-2026-2` bizonylat operation key alapján visszakereshető volt (`teszt=true`, `SZ`, 2026-12-03, 1000/270/1270 HUF); a PDF-lekérés 19 882 bájtos PDF-et adott. A kiállítási válasz önmagában nem tartalmazta a számlaszámot.
- A tesztfiók igazolta a számlázási és PDF útvonalat, de a provider issue és kiválasztás továbbra is fail-closed: a tesztben használt seller snapshot nem a tenant tényleges kibocsátóadata volt, és jogi megfelelőségi ellenőrzés még nincs.

- A Számlázz adapter hálózat nélküli preflighttal ellenőrzi a normál piszkozat, Agent-kulcs, magyar eladó-pillanatkép és számlamezők helyi teljességét; a kiállítási capability továbbra is le van tiltva.
- A közvetlen kiállítás blokkoló oka az adapterben az eladófiók egyezésének és a jogi számlázási szerződésnek a hiányzó igazolására frissítve; a PHP 8.5 CI és az XSD fixture már teljesült.
- A Számlázz XML-mapper Pint-formázása egységesítve a PHP 8.5 CI szabályaival.
- A #61 lint eredményében jelzett `braces_position` és `not_operator_with_successor_space` Pint-szabályok igazítva.

- A közvetlen `issue()` ismét fail-closed, amíg a provider preflight és capability nincs engedélyezve; regressziós teszt igazolja, hogy nem indul HTTP-kérés.

- A Pint folyamatos ellenőrzésében jelzett üres konstruktor-formázás és használatlan tesztimport javítva.

- A CI Pint által jelzett `braces_position` és `new_with_parentheses` eltérések javítva.

- A Számlázz.hu bizonytalan XML- és PDF-lekérdezés a hivatalos XSD szerinti struktúrát használja; a mapper-kimenetet helyi XSD fixture-rel teszteljük.

- A PR CI Larastan- és Pint-jelzései alapján a Számlázz mapper és tesztek statikus típusai/formázása javítva.

- A közvetlen `issue()` a tiltási guarddal kezdődik, hogy hiányos számlaadatok se cseréljék fel a fail-closed hibát validációs üzenetre.
- A Számlázz.hu reconciliáció az operation key alapján keresi vissza a nem ismert számlaszámú bizonytalan műveletet; a teszt import-sorrendje a Pint szabályához igazítva.
- Számlázz.hu Agent adapter, multipart XML kliens, XML/PDF lekérdezési alap és válaszhiba maszkolás. A választható provider-regisztráció szerződéshiány miatt ki van kapcsolva.
- A kötelező DTO-adatok hiánya miatt issue/MODIFY/STORNO fail-closed; Core szerződésbővítés szükséges a jogszerű kiállítás előtt.
- Az egyeztetés a provider XML-válaszát és az operation key-t használja; az ismeretlen eredmény uncertain marad. A kapcsolatellenőrzés HTTP-kérést végez, a blokkolt issue műveletet a modul nem hirdeti támogatottnak.
- Timeout utáni egyeztetés operation key alapján is működik akkor, ha a számlaszámot még nem kaptuk meg.
- A Composer-csomag explicit Invoicing-függőséget deklarál.
- Issue XML mapper es operation-key uncertain reconcile elokeszitve explicit HU VAT allowlisttel; operation capability tovabbra fail-closed a PHP 8.5 CI es fixture-XSD ellenorzesig.
- A Számlázz adapter Pint-formázási hibáinak javítása a konstruktor kapcsos zárójeleinél és a tesztek tagadó hívásainál.
