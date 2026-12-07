# Invoicing – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Invoicing/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Invoicing`.

## 2.0.0 (fejlesztés alatt)

- A privát számlázó-API PDF-végpontja (`GET /invoices/{id}/pdf`) sikeres letöltéskor `privacy.access.exported` bejegyzést ír (`purpose = private_api`, a kliens bérlője, aktor nélkül).
- A számlalista és a számla-PDF megtekintése a Core `PersonalDataAccessLog` szerződésén át `privacy.access.*` bejegyzést ír az audit naplóba (a vevő adatait érintő olvasás; érték nélkül).
- Privát számlázó-API: `GET /invoices/{id}/pdf` (archivált PDF, csak a kliens saját számlájára), sandbox/éles mód a hozzáféréseken (`invoicing_api_grants.mode`, alap `sandbox`, sandboxban `409 sandbox_mode`), `RequirePrivateApiScope` útvonal-middleware, `ft:private-api:list` és `ft:private-api:revoke` (`--all` vészleállítás), a `createGrant` új `PrivateApiMode` paramétere és a `revokeAllGrants` szerződés-metódus; a belső integrációs útmutató 1.1.0, `ft-private-invoicing-api` skill, `PrivateApiGuideTest`.
- A számlalista lapozott és kereshető (`page`, `search`, `status`); a lista JSON-válasza `pagination` és `filters` mezőt kap.
- CI: a `frontend` lépés `scripts/check-private-api-concealment.sh`-val ellenőrzi, hogy a build nem említi a rejtett API-t.
- Privát (rejtett) számlázó-API első szelete a `invoicing.private-api` rejtett flag mögött: saját, hash-elt, jogosultság-szűkített token (`vdl_…`), platform admin által kiadott hozzáférés felhasználónként és bérlőnként, `POST/GET /invoices`, `POST /invoices/{id}/issue` idempotencia-kulccsal, egységes 404 minden hibára, külön limiterek, hívásnapló (`ft:private-api:prune-calls`), platformszintű audit. Új `ContractsPrivateApi` névtér, négy új tábla (`invoicing_api_grants`, `_tokens`, `_requests`, `_calls`; csak bővítő migráció). Admin felület: `/admin/integrations`.
- A NAV technikai felhasználó hitelesítő adatainak mentése auditált (`invoicing.nav_credentials.changed`): a bejegyzés csak a megváltozott mezők nevét (`set` / `changed` / `removed`), a bérlőt és az aktort tartalmazza, értéket soha. A mezők körét a `NavTechnicalUserCredentials::FIELDS` állandó adja.
- A tenant NAV technikai hitelesítőadatai a NAV Incoming és a külön HU-only ReceiptData modul számára közös, titkosított Invoicing-szerződésből érhetők el; nem kerülnek vissza API-válaszba.
- Az Invoicing oldalon a NAV Incoming és ReceiptData beállítási hivatkozás csak magyar bérlőnek jelenik meg.
- Valós RustFS/S3 integrációs teszt került be a privát PDF-láthatóságra, a hitelesített letöltési útvonalra és a tenantok közötti hozzáférés-tiltásra; a futtatás CI-re vár.
- A Számlázz bizonytalan művelet-egyeztetése a hivatalos XML válaszból ellenőrzi a dokumentumtípust és a keltezést; hibás dátum vagy eltérő típus esetén bizonytalan marad.
- A provider eredmény opcionális, ténylegesen visszaadott számladátuma a szinkron és aszinkron kiállítás lezárásakor rögzül; uncertain eredmény nem változtatja meg a dátumot.
- A provider lifecycle teszt Pint által jelzett fölösleges üres sora eltávolítva.
- A provider preflight lifecycle teszt a PDF-archiváló jobot queue fake-kel izolálja, és az egyetlen dispatchét ellenőrzi a szinkron teszt queue helyett.
- B16 PHP 8.5 Dockerben az archiváló job célzott tesztjei 2/2 (7 assertion), a lifecycle regressziós teszt 6/6 (52 assertion) sikeres.
- A provider preflight CI-ben talált statikus hibái javítva: eltávolítva a duplikált vevőcím argumentumokat, a teszt nullable snapshotot explicit módon szűkít.

- A provider művelettípusa a zárolt aktuális számlarekordból származik, így a capability/preflight ellenőrzés és a külső kérés azonos művelettípust használ.
- Provider preflight szerződés ellenőrzi a tenant provider-konfigurációt és mappingeket az uncertain művelet-foglalás előtt; hiányzó adapter-preflight esetén a kiállítás fail-closed.
- A `InvoiceData` most a strukturált vevő-utcát és házszámot is átadja az adaptereknek.
- A prepared számlasor dokumentációja tartalmazza az explicit VAT treatment mezőt; a teszt a Core nyilvános VAT contractján keresztül ad katalógusadatot.

- A számlasor ÁFA-kezelésének kiállítás előtti ellenőrzése a tárolt snapshot stringet biztonságosan Core enumra alakítja.

- A Core VAT treatment PR CI által jelzett Pint import- és névhasználati hibái javítva.

- Az archiváló queue job tenant azonosító metódusának visszatérési típusa a tényleges `int` értékre szűkült, hogy megfeleljen a Larastan statikus ellenőrzésének.

- A provider még nem elkészült PDF-válasza retryzható queue hibát okoz, így a Billingo HTTP 202 feldolgozása nem marad észrevétlenül archiválatlan.

- Provider PDF-archiválás tenant-aware, retryzható queue jobban történik; a privát S3-írás idempotens maradt.

- A provider-szerződés üzleti mezői a számla keltével, teljesítési és fizetési határidővel, fizetési móddal, számlanyelvvel, strukturált vevő-utcával/házszámmal, tétel-mértékegységgel és explicit ÁFA-kóddal egészültek ki; a piszkozat felület kezeli ezeket.
- InvoiceProvider szerződés issue, módosítás, sztornó, idempotenciakulcs, kapcsolatpróba és PDF-lekérés műveletekkel.
- Atomos, bérlőnkénti és évenkénti fejlesztői számsor `lockForUpdate()` zárolással; kiállítási státusz, számlaszám és audit-esemény. A szolgáltató marad a hivatalos számlaszám forrása.
- Kiállításkor befagyasztott eladói snapshot a Core tenant-profil szerződésén át; a módosító és sztornó az eredeti snapshotot és provider-kódot örökli.
- Piszkozat módosító és negatív összegű sztornó bizonylat az eredeti számlához kapcsolva; kiállított számla nem szerkeszthető és nem törölhető.
- A Könyvelő csak olvashatja a számlákat; kezelési és kiállítási jogosultságot nem kap.
- `InvoicePdfArchive`: validált PDF privát S3 objektumtárba mentése, tenant-kulcs és biztonságos letöltési végpont. Saját PDF-renderer és provider PDF-letöltés bekötése még nincs.
- A fejlesztői számozó alapból tiltott, és csak `local`/`testing` környezetben engedélyezhető; provider adapter nélkül éles számlakiállítás nem történik.
- Tenantonként egy aktív provider választható adapter-regiszterből; provider-kódonként titkosított hitelesítő adatok, titokmentes kiválasztási audit és konfigurációs GET/PUT végpontok.
- Provideres kiállítás az aktív providerrel fut, az eredeti providerhez kötött módosítást/sztornót támogatja; minden külső hívás előtt idempotens bizonytalan műveletet foglal, és külső számozást használ.
- Aszinkron provider-eredmény a tenant-scope-olt `RecordInvoiceProviderResult` szolgáltatáson keresztül zárható le; az ismeretlen vagy hiányos eredmény nem indít újraküldést.
- Kezelői státusz-egyeztető végpont és UI művelet `uncertain` státuszú számlákhoz; ez kizárólag lekérdez, nem indít újra számlaküldést.
- A webes kiállítási visszajelzés megkülönbözteti a biztos sikert a függőben/bizonytalan szolgáltatói választól.
- A provider-szerződés üzleti adatai bővültek teljesítési és fizetési határidővel, fizetési móddal, számlanyelvvel, tétel-mértékegységgel és explicit ÁFA-kóddal; a provider-specifikus partner-/tömb-azonosító adapterbeállítás marad.
- A provider-kérés időpontja külön mező; az `issued_at` csak megerősített számlakiállítást jelöl, és a provider által visszaadott dátumot tárolja.
- Sikeres provider-válasz után a szolgáltató PDF-je a privát S3 archívumba kerül, ha letölthető.
- Új Invoicing modul (`fountaintrade/module-invoicing` 2.0.0): bérlői piszkozat-számlák rögzített vevő-pillanatképpel és tételekkel.
- `invoicing_invoices` / `invoicing_invoice_lines` táblák; `InvoiceDirectory`, `InvoiceData`, `InvoiceLineData`, `InvoiceStatus` szerződés.
- Piszkozat CRUD (`/app/invoicing`), en/hu felület és súgó; nettó/ÁFA/bruttó a Core `VatCalculator`-ral, bérlői pénznemben.
- `InvoiceDrafted`, `InvoiceUpdated`, `InvoiceDeleted` események és audit; `invoicing.invoices.view` / `.manage` jogosultságok.
- `InvoiceDirectory::between(from, to)` a riportokhoz (zárt időszak, `created_at` szerint).
- PDF-renderer és objektumtárba mentés, aktív provider-feloldás, külső szolgáltatói modulok, NAV-adatszolgáltatás és országonkénti jogi validáció külön szelet.
