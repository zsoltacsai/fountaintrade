# InvoicingBillingo modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/InvoicingBillingo/AGENTS.md`](../../../modules/InvoicingBillingo/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Friss állapot (2026-12-03)

- A Billingo v3 `organization-settings/profile` válaszát a beállítási felületről indított, jogosultságvédett ellenőrzés egyezteti a tenant seller profillal (név, adószám, ország, irányítószám, város, cím, megadott csoport- és EU-adószám). A kiválasztott számlatömbnek és bankszámlának szerepelnie kell a v3 katalógusban, a bankszámlaszámnak egyeznie kell a tenant bankAccount/IBAN mezővel. Csak app-key HMAC és időbélyeg marad az adatbázisban; beállításváltozáskor a proof törlődik.
- A v3 POST-útvonal és reconcile közös, a bérlőből és a számla azonosítójából képzett, 32 hex karakteres hash `vendor_id`-t használ (számlánként stabil, ezért a végleges elutasítás után visszaállított piszkozat újrakiállításakor is ugyanaz); az operation key nincs kiküldve. A POST előtt az adapter lekérdezi a `GET /documents/vendor/{vendor_id}` végpontot: ha a bizonylat már létezik (a „végleges” elutasítás ellenére létrejött), átveszi, nem küld újabb POST-ot. A számlakiállítás csak a `Europe/Budapest` szerinti aktuális számladátummal fogadható el, a Billingo visszaadott dátumának pontosan egyeznie kell.
- **Kiállítási kapcsoló:** az `invoicing-billingo.issuance_enabled` az `INVOICING_BILLINGO_ISSUANCE_ENABLED` környezeti változóból jön (a gyökér `config/invoicing-billingo.php`-ban, a modul-konfig csak az alapértékeket adja; `compose.prod.yaml`: alapból `false`; `FILTER_VALIDATE_BOOL`, hibás vagy hiányzó érték = KI). Amíg KI, a `Billingo` nincs az `invoicing.providers` listában (nem választható), és `supportsOperation()` is `false`; BE állapotban a `InvoicingBillingoServiceProvider::boot()` felveszi a listába. Élesben csak a Tulajdonos kapcsolja be a [`go-live-checklist.md`](../../operations/go-live-checklist.md) szerint; a bérlői kiállítás ekkor is csak ellenőrzött kibocsátói profillal, leképezésekkel és aznapi számladátummal indulhat (fail-closed). Az `ft:preflight` `invoicing-billingo-*` ellenőrzései mutatják az állapotot (kulcs nélkül). Módosító/sztornó még nem támogatott. Valódi API POST nem történt, jogi mező-ellenőrzés és teszt/CI még hátravan.

- Billingo saját tenant-beállítás, partner- és explicit ÁFA-mapping táblák/modellek, tenant-scoped repository és buyer-snapshot HMAC fingerprint került a külön mapping PR-be.
- A vevő-pillanatképből csak alkalmazáskulccsal készített, tenantonként eltérő fingerprint tárolódik; nyers vevőadatot a mapping tábla nem tárol.
- Application key rotációja után a fingerprint újragenerálódik; külön kulcsrotációs támogatásig a partner mappingeket újra fel kell venni.
- A normál issue API-kéréstérkép elkészült, de a provider selection és `supportsOperation()` továbbra is false; módosítás/sztornó fail-closed. Deviza csak HUF, mert a Core még nem ad árfolyam snapshotot. A partner mapping GET/PUT/DELETE API szerveroldali InvoiceDirectory lookupot, invoicing.invoices.manage jogosultságot és numeric partner_id validációt használ; PII/fingerprint HTTP input nem fogadható el. A törlés tenant context és invoice tenant-egyezés után HMAC fingerprint alapján történik.
- Teszteredmény a PR CI után kerül rögzítésre; éles API-hívás nem történt.

A projekt-szintű szabályok a gyökér `AGENTS.md`-ben vannak; ez a fájl csak a Billingo adapterre vonatkozik.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- API-kulcs kizárólag tenantonkénti `InvoiceProviderCredentials` objektumból olvasható.
- Kapcsolatpróba a `GET /documents?per_page=1` végponttal működik.
- Bizonytalan művelet egyeztetése a `GET /documents/vendor/{vendor_id}` végponttal történik; egyezés hiánya nem indít ismételt kiállítást.
- Végleges elutasítás (`InvoiceProviderRejected`): a `POST /documents` 4xx válasza a 408, 409, 425 és 429 kivételével; az adatok nem leképezhetők vagy a kibocsátó-profil már nem egyezik (`UnsupportedInvoiceData`, a kiállítás ki van kapcsolva); az egyeztetés 404-e (`document_not_found`). Időtúllépés, kapcsolati hiba, 5xx és a fenti kivételes 4xx-ek bizonytalanok maradnak. A Billingo válasz-törzse nem kerül naplóba vagy kivételbe.

- Az egyeztetés csak az eredeti számla normál/módosító/sztornó típusának megfelelő provider dokumentumot fogadja el.
- PDF a `GET /documents/{id}/download`, NAV-státusz a `GET /documents/{id}/online-szamla` végponton kérhető le.
- A NAV-státusz olvasó csak a formai ellenőrzésen átment `status` kódot adja vissza; teljes provider payloadot nem továbbít.
- A tenant settings GET/PUT, partner mapping GET/PUT/DELETE és VAT mapping GET/POST/DELETE backend végpontjai `invoicing.invoices.manage` jogosultság mögött vannak. A partner mapping szerveroldali, tenant-scoped invoice lookupot használ; nyers vevőadat vagy kliensoldali fingerprint nem fogadható el. A kiállítás, módosítás és sztornó fail-closed marad.
- A provider nincs regisztrálva az Invoicing választható adapterei között, amíg a provider-specifikus konfiguráció, mapping és kötelező mező-ellenőrzés nincs kész.
- A választest és a titkok nem kerülnek naplóba vagy hibaüzenetbe.

## Nyitott feladatok

- A provider kiállítása csak a jogi számlatartalom és a provider konfigurációs felület CI-ellenőrzése után értékelhető újra. A `DocumentInsert` nem fogad `invoice_date` mezőt; az implementáció ezért kizárólag mai számladátumot enged, de a szolgáltatói tesztfiókos POST-minta és visszatérő mezők még nincsenek ellenőrizve.
- A v3 tesztprofil API-kulcsával korábban csak olvasó próba történt; a kapcsolat működött, és egy letöltött PDF szövegében megjelent a `TESZT` jelölés. Új számlát ebben a körben nem hoztunk létre.
- A beállítási oldal v3 katalógusbetöltése az API dokumentációja alapján elkészült; ellenőrző teszt és CI még nem futott.
