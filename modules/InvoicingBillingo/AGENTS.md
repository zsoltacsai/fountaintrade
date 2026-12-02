# InvoicingBillingo modul – ügynöki leírás

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Billingo adapterre vonatkozik.

## Cél

Billingo API v3 integráció az Invoicing provider szerződésén keresztül. A NAV Online Számla itt csak kiállított Billingo-dokumentum státuszának lekérésére szolgál; a NAV-adatszolgáltatás külön modul.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- API-kulcs kizárólag tenantonkénti `InvoiceProviderCredentials` objektumból olvasható.
- Kapcsolatpróba a `GET /documents?per_page=1` végponttal működik.
- Bizonytalan művelet egyeztetése a `GET /documents/vendor/{vendor_id}` végponttal történik; egyezés hiánya nem indít ismételt kiállítást.
- Az egyeztetés csak az eredeti számla normál/módosító/sztornó típusának megfelelő provider dokumentumot fogadja el.
- PDF a `GET /documents/{id}/download`, NAV-státusz a `GET /documents/{id}/online-szamla` végponton kérhető le.
- A NAV-státusz olvasó csak a formai ellenőrzésen átment `status` kódot adja vissza; teljes provider payloadot nem továbbít.
- A kiállítás, módosítás és sztornó fail-closed; a jelenlegi Invoicing DTO nem tartalmaz minden Billingo által kötelező mezőt.
- A provider nincs regisztrálva az Invoicing választható adapterei között, amíg a DTO-szerződés nem bővül; a félkész kiállító nem jelenik meg használhatóként.
- A választest és a titkok nem kerülnek naplóba vagy hibaüzenetbe.

## Nyitott feladatok

- Invoicing DTO és persistencia bővítése a partner-/tömb-azonosítóhoz és az összes számlázási mezőhöz.
- A provider kiállítási és módosítási adatleképezése csak a szerződés bővítése után kapcsolható be.
- Valódi Billingo tesztfiókos próba nincs elvégezve.

## Átadási napló

### 2026-12-02, Codex, Billingo egyeztetési művelettípus
- Készült: reconciliation összeveti a visszaadott Billingo dokumentumtípust az invoice normal/modification/storno típusával; eltérésnél uncertain marad. Regressziós teszt készült.
- Kipróbálva: `git diff --check`; Docker/PHP-teszt nem futott.
- Következő: a B16 PR CI eredményét ellenőrizni; a Billingo issue API továbbra is fail-closed a hiányzó mezők miatt.

### 2026-12-02, Codex
- Készült: Billingo API v3 olvasó/egyeztető adapter és fail-closed kiállítási határ.
- Kipróbálva: hivatalos OpenAPI 3.0.15 mező- és végpontellenőrzés. Kódteszt és Docker CI még nincs.
- Következő: B16-on teljes CI, majd a nyitott Invoicing-szerződés áttekintése.
