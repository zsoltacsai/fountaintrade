# InvoicingBillingo – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingBillingo/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingBillingo`.

## 2.0.0 (fejlesztés alatt)

- Javítva a Billingo beállítási oldal Vite+ formázása.
- Javítva a Billingo konfigurációs katalógus és az issue provider teszt Pint-formázása.
- Javítva a Billingo seller-verifier Larastan típusjelölése, és statikussá téve a hibaüzenet-fordítás kulcsválasztása, hogy az i18n audit felismerje a dinamikusan kért üzeneteket.
- Hozzáadva a számlatömb- és bankszámla-lista betöltése a hivatalos Billingo API v3 végpontjaiból; a bankszámlaszám csak maszkolt utolsó négy karakterrel jelenik meg.
- A provider reconciliation az issued Billingo dokumentum dátumát validálja és rögzíti; hiányzó vagy hibás dátum esetén bizonytalan állapot marad.
- Javítva a Billingo issue provider és dokumentummapper Pint-formázása.
- Hozzáadva regressziós teszt a Billingo issue payload tenant mappingjeire és a számladátum kitalálásának tiltására.
- Előkészítve a normál Billingo `DocumentInsert` lokális leképezése tenant-scoped számlatömb-/bankszámla-, partner- és explicit VAT mappinggal; a provider issue útvonala fail-closed marad, külső POST nincs.
- Hozzáadva a helyi provider preflight, amely a tenant mappingeket és a Core dátum szerinti VAT treatmentet ellenőrzi provider HTTP kérés nélkül. A kiállítás továbbra is alapból tiltott: a Billingo `DocumentInsert` nem fogad számladátumot, az eladói profilt konfigurációkor ellenőrizzük és a kiállítási dátumot a Billingo válaszából egyeztetjük.
- A tenant contextet hordozó mapping directory, dokumentummapper és provider scoped életciklusra váltott; a modul Composer-függősége most explicit módon tartalmazza a Core csomagot.
- A Billingo settings oldal az Inertia csomag facade-ját használja; a partner mapping API elutasítja a vevő PII és fingerprint request mezőit.

- Hozzáadva a jogosultságvédett tenant settings GET/PUT backend API és a bemenetvalidáció.
- Hozzáadva a tenant számlatömb-, bankszámla-, explicit VAT mapping- és vevőpartner-beállítási felület magyar és angol fordítással.
- Hozzáadva a jogosultságvédett tenant VAT mapping listázás, létrehozás és törlés API-ja validációval; partner mapping API szerveroldali invoice lookupkal elkészült: jogosultságvédett GET/PUT/DELETE, kizárólag partner_id input, HMAC-alapú törlés.
- Tenant-szintű számlatömb- és bankszámla-beállítás, partnerkapcsolat és explicit canonical ÁFA-kód mapping tárolása; a vevőazonosító HMAC fingerprint, nyers vevőadat nem kerül a mapping táblába.
- Hozzáadva a Billingo API v3 kapcsolatpróba, vendor ID alapú egyeztetés, PDF-letöltés és Online Számla státusz-lekérés.
- A számlakiállítás fail-closed, és az adapter nem választható, amíg a teljes számlamező-leképezés és provider-validáció nincs kész.
- NAV státusz lekérése csak egy ellenőrzött státuszkódot ad vissza, nem továbbítja a teljes provider payloadot.
- A módosító és sztornó bizonylat az eredeti számla meglévő provider-azonosítóját használja; ellenőrzi a számlaeredet/provider egyezését, és hiányzó vagy más providerhez tartozó referenciánál fail-closed.
- Az operation key alapján megtalált dokumentum csak akkor zárja le a bizonytalan műveletet, ha a dokumentum típusa megfelel az eredeti számlának.
- A Billingo beállítási oldal egységes Vite+ formázást kapott.
- Hozzáadva a jogosultságvédett kibocsátói ellenőrzés: a Billingo v3 profil, kiválasztott számlatömb és bankszámla összevetése a tenant számlázási profiljával; csak HMAC-ujjlenyomat és ellenőrzési idő tárolódik.
- Hozzáadva a v3 dokumentum-POST és operation key alapú, tenantonként rövidített `vendor_id`; a provider válasz és egyeztetett dátum ellenőrzése szigorú, az aznapi budapesti számladátum az egyetlen elfogadott.
- A provider kiállítási képessége külön konfigurációs kapcsolóval alapértelmezetten kikapcsolt; módosítás és sztornó továbbra sem támogatott.
