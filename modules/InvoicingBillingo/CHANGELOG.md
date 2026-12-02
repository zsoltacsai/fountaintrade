# InvoicingBillingo – változásnapló

## 2.0.0 (fejlesztés alatt)

- A módosító és sztornó bizonylat az eredeti számla meglévő provider-azonosítóját használja; ellenőrzi a számlaeredet/provider egyezését, és hiányzó vagy más providerhez tartozó referenciánál fail-closed.
- Hozzáadva a Billingo API v3 kapcsolatpróba, vendor ID alapú egyeztetés, PDF-letöltés és Online Számla státusz-lekérés.
- A számlakiállítás fail-closed, és az adapter nem választható, amíg az Invoicing szerződésből hiányoznak kötelező Billingo-adatok.
- NAV státusz lekérése csak egy ellenőrzött státuszkódot ad vissza, nem továbbítja a teljes provider payloadot.
- Az operation key alapján megtalált dokumentum csak akkor zárja le a bizonytalan műveletet, ha a dokumentum típusa megfelel az eredeti számlának.
