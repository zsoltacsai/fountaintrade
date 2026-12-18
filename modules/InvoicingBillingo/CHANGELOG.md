# InvoicingBillingo – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/InvoicingBillingo/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog InvoicingBillingo`.

## 2.1.1

- Az útvonalai a `invoicing.provider-visible:billingo` middleware mögé kerültek: a saját számlázó platform-szintű élesítése után 404 (a főadmin `invoicing.legacy-providers-visible` felülbírálatáig); a kód, a tesztek és az adatok változatlanok.

## 2.1.0

- `BillingoTenantData`: a bérlő törlésekor a Billingo-beállítás, a partner- és az ÁFA-megfeleltetés törlődik.
- A kiállítás és az egyeztetés összeveti a Billingo-bizonylat összegeit és tételeit a helyi számlával; eltérésnél `Uncertain` hibakóddal.
- Az ÁFA-leképezés mentéskor és leképezéskor ellenőrzi a Billingo-kódot a kulccsal szemben.
- Bérlőnkénti `invoicing-billingo.provider` flag (a beállítási útvonalak is mögötte), a Billingo minden beállítása auditnaplózott, a partner egyeztetése a vevővel mentéskor és kiállítás előtt.
- A `vendor_id` tartalmazza a telepítési azonosítót (`INVOICING_BILLINGO_INSTALLATION_ID`, kiállításhoz kötelező); az egyeztetés a régi azonosítóra is visszaesik.
- A kimenő Billingo-hívások nem követnek átirányítást; a `catalog` és a `verify-seller` ráta-korlátos.

## 2.0.1

- Javítás (Fable K2): a `BillingoBuyerFingerprint` és a `BillingoSellerProfileVerifier` `scoped` kötésű (nem singleton), mert bérlői környezetet használnak.

## 2.0.0

- Sztornó a Billingóban (`POST /documents/{id}/cancel`, csak BE kiállítási kapcsolónál) és az eredeti dokumentumot olvasó egyeztetés; a módosító okirat fail-closed marad.
- A kiállítás és az egyeztetés a Billingo-válasz `currency` mezőjét is összeveti a számla pénznemével (`currency_mismatch`, `uncertain` marad; a mező hiánya nem hiba). Új tesztek a sztornó és a származtatott egyeztetés széleseteire.
- A sztornó egyeztetése a mért Billingo-válaszalakhoz igazodik: a sztornót a `type=cancellation` listából (lapozva, legfeljebb 5 oldal, az eredeti számladátumától) keresi azon `related_documents[].id` alapján; a `Duplicate vendor id` 400 a meglévő dokumentum átvétele (nem végleges elutasítás); az ismételt sztornó `Cannot cancel the document` 400 `uncertain`; az `onlineSzamlaStatus` 404-re `unknown` állapotot ad.
- A `POST /documents` 4xx válasza (408, 409, 425, 429 nélkül), az `UnsupportedInvoiceData` és az egyeztetés 404-e `InvoiceProviderRejected`-ként jelenik meg; a többi hiba bizonytalan marad.
- A `vendor_id` a bérlőből és a számla azonosítójából képződik (számlánként stabil), és a kiállítás POST-ja előtt a `GET /documents/vendor/{id}` ellenőrzi, létezik-e már a bizonylat; ha igen, az adapter átveszi, nem duplikál.
- Az `issuance_enabled` az `INVOICING_BILLINGO_ISSUANCE_ENABLED` környezeti változóból jön (alapból KI); BE állapotban a provider felkerül az `invoicing.providers` listába.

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
