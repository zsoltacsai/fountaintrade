# InvoicingBillingo modul – ügynöki leírás

A projekt-szintű szabályok a gyökér AGENTS.md-ben vannak; ez a fájl csak a Billingo adapterre vonatkozik.

## Cél

Billingo API v3 integráció az Invoicing provider szerződésén keresztül. A NAV Online Számla itt csak kiállított Billingo-dokumentum státuszának lekérésére szolgál; a NAV-adatszolgáltatás külön modul.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- API-kulcs kizárólag tenantonkénti InvoiceProviderCredentials objektumból olvasható.
- Kapcsolatpróba a GET /documents?per_page=1 végponttal működik.
- Bizonytalan művelet egyeztetése a GET /documents/vendor/{vendor_id} végponttal történik; egyezés hiánya nem indít ismételt kiállítást.
- Az egyeztetés csak az eredeti számla normál/módosító/sztornó típusának megfelelő provider dokumentumot fogadja el.
- PDF a GET /documents/{id}/download, NAV-státusz a GET /documents/{id}/online-szamla végponton kérhető le.
- A NAV-státusz olvasó csak a formai ellenőrzésen átment status kódot adja vissza; teljes provider payloadot nem továbbít.
- A kiállítás, módosítás és sztornó fail-closed; a provider nincs regisztrálva, amíg a tenant konfiguráció, mapping és kötelező mező-ellenőrzés nem kész.
- A tenant-beállítás (számlatömb, eladói bankszámla), a Billingo-partner mapping és az explicit canonical ÁFA-kód mapping Billingo-modul saját tenant_id-s tábláiban tárolódik.
- A vevő-pillanatképből csak alkalmazáskulccsal készített, tenantonként eltérő HMAC fingerprint kerül partner mapping táblába; a nyers vevőadatot mapping tábla nem tárol.
- Application key rotációja után a vevő fingerprint újragenerálódik; a partner mappingeket újra fel kell venni, amíg külön kulcsrotációs támogatás nincs.

## Nyitott feladatok

- Konfigurációs UI/API és jogosultsági szabály a tenant partner-/számlatömb-beállításhoz és explicit VAT mappinghez.
- A provider kiállítási és módosítási adatleképezése a fenti beállítások és a releváns számlamezők validációja után kapcsolható be.
- Valódi Billingo tesztfiókos próba nincs elvégezve.

## Átadási napló

### 2026-12-02, Codex, tenant mapping tárolás
- Készült: Billingo saját tenant-beállítás, partner és explicit VAT mapping modellek/táblák, tenant-scoped repository és buyer-snapshot HMAC fingerprint; a provider issue/módosítás/sztornó és kiválaszthatóság fail-closed marad.
- Kipróbálva: a tesztek és CI eredménye a PR után rögzítendő; live API-hívás nem történt.
- Következő: a konfigurációs UX/API, majd a Billingo request mapping és provider reconcile/PDF archive integráció.
