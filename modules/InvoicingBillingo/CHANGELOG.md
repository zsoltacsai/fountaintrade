# InvoicingBillingo – változásnapló

## 2.0.0 (fejlesztés alatt)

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
