# Invoicing – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/Invoicing/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog Invoicing`.

## 2.17.0

- Beállítás-varázsló lépés (`core.onboarding` mögött): számlázó-mód választása (`Onboarding\InvoicingModeStep`), amely nem tárol és nem kér hozzáférést, csak a meglévő beállító oldalra visz.
- Új `Country\OpenTaxReports` szerződés: a bérlő nem lezárt adatszolgáltatási sorainak száma.

## 2.16.0

- `ExternalDraftInvoices` szerződés: számlapiszkozat létrehozása külső bizonylatból külső hivatkozás szerinti egyediséggel (SZ6); a közös piszkozat-magra épül; az egyediség a számla új `external_*` oszlopain és egyedi indexén él (bővítő migráció); `invoicing.external-drafts` flag (alapból ki) és az `invoicing` modul csomag-jogosultsága kapuzza.
- `ExternalInvoiceDraft::$expectedTotals`: elvárt nettó, ÁFA és bruttó összeg; eltérésnél `totals_mismatch`, a piszkozat nem jön létre (C13).
- A Billingo és a Számlázz.hu elrejtése a saját számlázó platform-szintű élesítésekor (`invoicing.own-invoicer-live`; főadmini felülbírálat: `invoicing.legacy-providers-visible`, platformra vagy bérlői kivételként): `LegacyProviderPolicy`, szerveroldali tiltás az új kapcsolatra és a választásra, rejtett menü; a meglévő kapcsolat működése, a kód és az adatok változatlanok.
- Új kiállítás tiltása rejtett régi szolgáltatóval a meglévő kapcsolatnál is (`legacy_provider_retired`: felület 422, privát API 409, szolgáltatás-belépő `InvalidInvoice`); a megkezdett folyamatok, az olvasás, a PDF, az export és a sztornó marad. A felülbírálat írási útja csak platform adminé (`PUT|DELETE /admin/invoicing/legacy-providers`, `platform`+`platform.2fa`), naplózva.
- OI10: a `TaxAuthorityReporter::submit()` új, kompatibilis kivétel-szerződése: `TaxReportNotSent` (`TaxReportNotSentReason`: `RetryLater`, `Halted`, `Rejected`) jelzi, hogy a kérés biztosan nem ment el; más megvalósítóra nincs hatása.
- OI12: kompatibilis szerződésbővítés az ellenőrzési adatexporthoz: `Contracts\Country\TaxAuditDataSource` (opcionális felület az országprofilon) és `TaxAuditDocumentUnbuildable`. Az `InvoiceCountryProfile` nem változott. Nincs migráció.
- OI13: kompatibilis szerződésbővítés a javító okirat adatszolgáltatásához: `Contracts\Country\DocumentCorrection`, `CorrectionLine`, `CorrectionLineOperation`, és az `IssuedDocumentData` új, nem kötelező `correction` mezője (alapérték `null`).
- 2.14.0: a számlalistán „E-mail” művelet és `InvoiceDeliveryDialog` a számla e-mailes küldéséhez, az előzményhez és az újraküldéshez (OI15 felület); a lista oldal új `deliveryEmailEnabled` prop-ja (`InvoiceDeliveries::available()`: flag és modul-jogosultság); `invoicing::delivery.ui.*` fordítások (hu, en).
- A számla e-mailes kézbesítése (OI15, `invoicing.delivery-email` flag, alapból ki): küldő, előzmény és újraküldő JSON végpont (`invoicing.invoices.send` / `invoicing.invoices.view`), kézbesítési napló és tiltólista (`invoicingmail_deliveries`, `invoicingmail_events`, `invoicingmail_blocks`), a `mail` soron futó `SendInvoiceDeliveryMail` a követett levélküldőn át, a `MailDeliveryStatusChanged` figyelője, claim-first küldés (`sending` állapot, nincs ismételt küldés összeomlás után), atomikus sebességkorlát, `event_key` alapú esemény-deduplikáció, az `ft:invoicing:reconcile-deliveries` helyreállító, 2 éves megőrzés (`ft:invoicing:prune-deliveries`; a tiltólista nem évül el); a PDF-letöltés auditja (`invoicing.invoice.pdf_downloaded`).
- 2.15.0: pénznem-választó és kézi árfolyam-mezők (`InvoiceCurrencyFields`) a számlaűrlap létrehozó és szerkesztő változatában; az árfolyam, a forrás és a forintos ÁFA a számlalistán; az `ExchangeRateResolver::availability()` és a `ForeignCurrencyAvailability` szerződés; a lista `foreignCurrency` és `exchangeRateSettingsUrl` prop-ja, a `tax_total_tax_currency_formatted` mező; `invoicing::invoicing.currency.*` fordítások (hu, en) (OI16 felület).
- Külföldi pénznem és forintos ÁFA a magban (OI16): `ExchangeRateResolver`, `ManualExchangeRate`, `ExchangeRateUnavailable` és `TaxCurrencyConverter` szerződés; a `DraftInvoices` külföldi pénznemű piszkozata az árfolyammal, forrással és nappal, a sztornó negált forintos ÁFÁval, a módosító és a sztornó az eredeti pénznemét és árfolyamát viszi; új `invoicing_invoices.tax_total_tax_currency` oszlop (bővítő migráció); `currency_code`, `exchange_rate`, `exchange_rate_source`, `exchange_rate_date` kérésmezők és hu/en hibaüzenetek.
- OI17 (QA): `invoicing_invoices.buyer_state` (bővítő migráció), `InvoiceData::$buyerState`, `DocumentBuyer::$state`, kérés és űrlap `buyer_state`, a módosító/sztornó másolja, az adatvédelmi export és a névtelenítés kezeli; a `CountryDisclosure` elhagyható `notices` listája.
- OI17: új `TenantSuppliedTaxRates` jelölő-interfész az országprofilokhoz: ha az eladó országának profilja megvalósítja, az `IssueInvoice` nem méri a sorokat a Core ÁFA-törzséhez (a sor adónevét és mértékét a profil `validate()`-je, a `readiness()` és a kulcsonkénti adóújraszámítás ellenőrzi kiállításkor a tárolt soron); más országra és jelölő nélkül a szabály változatlan. A `DocumentDraft::taxCurrencyConverter()` elfogadja a `null` adópénznemet (az amerikai profilnak nincs).
- OI18: új szerződéses osztályok: `Contracts\Country\AuthorityOutage` (egy adóhatósági kimaradás kezdete, vége és bérlője; platformszintűnél nincs bérlő) és `ReportsAuthorityOutages` (a jelentő opcionális felülete: `outagesSince(tenantId, since)`); `InvalidInvoice::issuanceBlocked()` (`issuance_blocked`) a vezérlő magyar és angol üzenetével (`invoicing::invoicing.errors.issuance_blocked`). A meglévő felületek nem változtak (a `TaxAuthorityReporter` érintetlen, a kimaradás-felület külön, opcionális).
- OI19: `Contracts\Operations\DeliveryHealth` és `Contracts\Country\AuthorityHealth` (+ jelentés-értékobjektumok), `Delivery\EloquentDeliveryHealth`; az `ApplyMailDeliveryStatus` `invoicing.delivery.bounced` naplóeseménye.
- OI21a: új jogosultságok a bejövő számlákhoz: `invoicing.incoming-invoices.view` (kezelő, könyvelő; a tulajdonos mindig) és `invoicing.incoming-invoices.sync` (kezelő; a tulajdonos mindig). A pénztáros egyiket sem kapja.
- OI6: az `AbstractCountryProfileContract` szerződéses tesztkészlet a `tests/Country` mappából a `src/Contracts/Testing` mappába költözött (`FountainTrade\Invoicing\Contracts\Testing`), hogy az országmodulok tesztjei a modulhatár-szabály megsértése nélkül örökölhessék.
- OI7: új jogosultság `invoicing.nav-credentials.manage` (Tulajdonos) a NAV technikai felhasználó kulcsainak kezelésére; az `invoicing.own.manage` ehhez nem elég, és leírásából kikerült az adóhatósági kulcs.
- A jogosultság angol és magyar címkéje a Core `permissions.php` fájljaiban van (a Core `MembersAndRolesPagesTest` minden jogosultságra címkét kér).
- OI9: a `TaxReportingStatusDirectory` szerződés kompatibilis bővítése `forInvoices(list<int>): array<int, TaxReportingStatus>` metódussal (a lista egy lekérdezéssel csatolja az állapotot); a számlalista soronként `tax_reporting` állapotot ad, ha a szerződésnek van megvalósítása és a hívó `invoicing.tax-reporting.view` jogosultságú, a felületen állapotjelvény (hu, en felirat). `DocumentOnly` számlánál az érték `null`.
- 2.16.0: felülvizsgálati javítócsomag. Új `Contracts\Country\SupersedesRejectedReports` képesség és `TaxReportingStatus::$retryable` mező (a számlalista „Bejelentés újraküldése” gombja); a számla „mai” dátuma a bérlő időzónájából jön (`DraftInvoices`, `RevertRejectedInvoice`, `ResolveUncertainInvoice`); a bizonytalan számla piszkozatba állítása előbb egyeztet a szolgáltatóval, kiállított számlát nem enged vissza; a `TaxCurrencyConverter` negatív célösszegnél tükrözött elosztást ad.

## 2.2.0

- Záró átvizsgálás (PR1): a bérlő törlése az éles NAV technikai felhasználót is törli, és minden bérlői `invoicing_*` táblára döntést követel a teszt.
- Összegkorlát (tétel nettó: 99 999 999 999, számla bruttó: 999 999 999 999 fő egységben) a webes és a privát API úton azonosan, 422-vel; a pénzoszlopok bővítő migrációval `bigint`-re bővültek (`*_minor`, `ft:invoicing:backfill-money-columns`).
- A sikertelen PDF-írás nem rögzül tároltként (`InvoicePdfWriteFailed`); egyedi, hibanaplózó `ArchiveInvoicePdf` és ütemezett `ft:invoicing:archive-missing-pdfs`.
- A záró írást a `RecordInvoiceProviderResult` végzi: a késő `Uncertain` eredmény nem írja felül az igazolt `Issued` számlát; a nem elérhető szolgáltató kiállítása elutasított.
- Új `provider_message_code` oszlop (bővítő migráció), `invoicing.provider_result_uncertain` naplóbejegyzés és a felületen megjelenő ok az `Uncertain` számláknál; az `InvoiceData` új, opcionális `providerMessageCode` mezője.
- `ft:invoicing:resolve-uncertain`: naplózott operátori feloldás (visszaállítás piszkozatra vagy kézzel ellenőrzött bizonylat megerősítése).
- Sztornózott vagy nyitott/kiállított módosítóval rendelkező eredetire nem készül új módosító vagy sztornó (`original_cancelled`, `original_modified`, `correction_in_progress`).
- A piszkozat-módosítás a mentett állapotot adja vissza; a sztornó piszkozat dátuma helyi (`Europe/Budapest`) nap; a privát API napi kiállítási kvótája zár alatt számolódik; a szolgáltatóhívó útvonalakon ráta-korlát van.
- `InvoiceReportSource::totalsBetween`: a határok félnyitott `[from, to)` pillanatok, csak a kiállított számlák (`issued_at` szerint) számítanak; a sztornó számlák külön mezőkben (`stornoCount`, `stornoNetTotal`, `stornoVatTotal`, `stornoGrossTotal`) jönnek. Új index: `invoicing_invoices (tenant_id, status, issued_at)` (bővítő migráció).
- `totalsBetween` pénznemenként csoportosít: `list<InvoiceTotals>` a visszatérési érték, az `InvoiceTotals` első, kötelező mezője a `currencyCode`. Az index migrációja az `OnlineSchema` (Inplace) úton fut, továbbra is bővítő.

## 2.1.0

- Javítás (Fable-átvizsgálás K4): az `InvoicePdfArchive::store` és a `TenantInvoiceExport` hibát dob, ha az objektumtár írása sikertelen; a számla `pdf_path` mezője nem jelöl nem létező fájlt, az export nem naplóz sikert.
- Javítás (Fable K2): a `PrivateApiAccess` kötése `scoped`, így a bérlői környezetet tároló szolgáltatás nem marad meg a sorfeldolgozó kérései között.
- A PDF-tár íráskor már az első számlaolvasást zárolja. Az archiváló feladat időkorlátja 60 másodperc.

## 2.0.0

- Az ÁFA kulcsonként kerekül (D27): a számla ÁFÁ-ja a kulcs nettó összegéből készül, és a kulcs sorai közt oszlik szét (3 × 5 Ft, 27%: nettó 15, ÁFA 4, bruttó 19); a sorok összege továbbra is egyezik a számla összegével.
- Új, additív `Contracts\InvoiceReportSource` (`totalsBetween`) és `InvoiceTotals`: adatbázis-szintű számla-összesítés a Reports modul riportjához (`Invoices\EloquentInvoiceReportSource`); az `InvoiceDirectory` változatlan.
- Új `Contracts\InvoiceProviderRejected` és `InvalidInvoice::providerRejected()`: végleges szolgáltatói elutasításnál az `uncertain` számla piszkozatba áll vissza (újra kiállítható), a hiba hibahivatkozással naplózódik; az egyeztetés a `invoicing.rejection_grace_seconds` után ugyanígy visszaállít, ha a szolgáltatónál nincs bizonylat.
- A pozitív szolgáltatói visszaigazolás a közben piszkozatba állított számlán `error` szinten naplózódik (`invoicing.provider_confirmation_ignored`); a visszaállítás a múltbeli számladátumot mai napra cseréli; a határidő előtti elutasítás `info` naplót kap; a privát API 409 `issuing_unavailable` `details.error_reference` mezőt ad; az egyeztetés visszaállítás-üzenete a hibahivatkozást is mutatja.
- A privát számlázó-API belső útmutatója 1.2.0: az átvételi teszt (terv 18.5) alapján pontosítva a kiértékelési sorrend, a pénzegység és kerekítés, a keresés válasza, a `can_issue` jelentése, az ütközések sorrendje és a sandbox-elvárások; az API viselkedése nem változott.
- Az `InvoiceProviderVolume` szerződés és az `EloquentInvoiceProviderVolume` megszűnt (OI2): a saját számlázó kvótája a kiállított saját bizonylatokat számolja, a magbeli számlák `uncertain` állapota önmagát is beleszámolta volna.
- Új jogosultságok: `invoicing.invoices.issue` (kiállítás, egyeztetés, módosító, sztornó; Tulajdonos, Vezető), `invoicing.invoices.send`, `invoicing.tax-reporting.view`, `invoicing.own.manage` (csak Tulajdonos); a webes kiállító végpontok és a privát API `invoices:issue` hatóköre az `issue` jogot kéri, a számlalista a `canIssue` jelzéssel rejti a kiállító gombokat (OI0b).
- `NavTechnicalUserSettingsDirectory`: környezet-paraméter (`NavEnvironment` `test`/`production`, alapértelmezett `test`), rotációs metaadat (`rotation()`, `markVerified()`), külön `invoicing_nav_production_credentials` tábla és `credentials_changed_at`/`credentials_verified_at` oszlopok (bővítő migráció); a `NavTechnicalUserCredentialsChanged` audit a környezetet is megnevezi, értéket nem.
- Közös NAV-szoftverkonfiguráció: `invoicing.nav.software` (`NAV_SOFTWARE_*`), név `Vendolum`, kapcsolattartó `contact@vendolum.com`; az `ft:preflight` a `softwareId` 18 karakteres alakját és a kapcsolattartó cím alakját ellenőrzi, a helyőrző azonosító (`NavSoftwareIdentifier::PLACEHOLDER`) élesben FAIL, egyébként WARN; a számlalista a `canIssue` és `canSend` jelzést külön kapja, a kiállító gombok nem függnek a `manage` jogtól.
- Az `ArchiveInvoicePdf` feladat az `invoicing` soron fut (`QueueName::Invoicing`).
- A platform-bérlő számláinál beállítható megőrzési idő (alap 13 év): a vevő-pillanatkép ennyi ideig megmarad, a tárolt PDF a lejárat után naplózottan törlődik (`ft:invoicing:prune-pdfs`), jogi tartással felfüggeszthető (`ft:invoicing:legal-hold`).
- A bérlő törlése után a számlák PDF-je 90 napig (`INVOICING_TENANT_EXPORT_DAYS`) megmarad, utána naplózottan törlődik (`ft:invoicing:prune-tenant-pdfs`); az ablakban az üzemeltető ZIP-be exportálhatja (`ft:invoicing:export-tenant-pdfs`), és a számlakönyv a bérlői adatexportban is szerepel.
- A platform-bérlő számláinak PDF-je külön S3-előtagra kerül (`platform/invoices/`), és egy alapból kikapcsolt, beállítható Object Lock/WORM hook (`INVOICING_PLATFORM_OBJECT_LOCK_ENABLED`) védheti a lejáratig.
- Új, additív `Contracts\InvoiceProviderDerivedReconciliation`: a származtatott dokumentum (sztornó, módosító) egyeztetése az eredeti dokumentum alapján, ha az adapter megvalósítja.
- Adatvédelmi alapok S8: `Privacy\InvoicingTenantData` (a munkaterület törlésekor a számlázói és NAV titkos beállítások, az API tokenek, hozzáférések és a hívásnapló törlődnek; a számlák maradnak); a szolgáltató címkézi a Core `TenantDataEraser` szerződéshez.
- Adatvédelmi alapok S8 QA: a munkaterület törlésének `retained` kimenete az API-kérés-nyilvántartást (`invoicing_api_requests`) is tartalmazza.
- Adatvédelmi alapok S7 (7a., D4): `Privacy\InvoiceBuyerPersonalDataSource` és `InvoiceBuyerPersonalDataEraser` (adószám-egyezés, a számla érintetlen); a `module.json` `requires` listája bővül a `customers` modullal.
- Adatvédelmi alapok: `Privacy\ExpiredInvoiceAnonymizer` (`ExpiredRecordAnonymizer`): a számviteli idő lejárta után a számlák vevő-pillanatképe (név, adószám, cím, megjegyzés, készítő) anonimizálódik; a számla összegei és sorai maradnak.
- Országprofil-szerződések az Invoicing magban (`Contracts\Country\*`): `InvoiceCountryProfile`, `InvoiceCountryProfileRegistry` (címkézett regisztráció, országonként egy profil), `TaxAuthorityReporter`, `TaxReportingStatusDirectory`, a csak olvasható adatobjektumok és az `AbstractCountryProfileContract` szerződéses tesztkészlet; a mag még nem hívja őket (saját számlázó, OI0a).
- `Contracts\Country\VatTreatmentCatalog`: országonként érvényesített `vat_rate_code` katalógus (a Core `VatRateResolver`-re építve, a profil `vatCodes()` listájára szűkítve).
- `Contracts\InvoicePdfStore`: az `InvoicePdfArchive` szerződéses felülete (a D28-útvonalak, a lenyomat és a bérlő-ellenőrzés változatlan).
- Additív számlamezők: vevő e-mail-címe (nem része a jogi pillanatképnek és az auditnak), EU-adószám, adóalanyiság, megjelenési forma, pénzforgalmi elszámolás jelzése, árfolyam és forrása; a webes és a privát API kérései ellenőrzik őket, a lejárati anonimizáló és az adatalanyi export kezeli a személyes adatot.
- A számla-PDF-ek lemeze az `APP_FILES_DISK` környezeti változóból jön (`invoicing.pdf.disk`, alapérték a `FILESYSTEM_DISK` értéke (éles telepítésben a compose `s3`-ra állítja); `InvoicePdfLocation::disk()`): az archiválás, a törlés, a bérlői export és a PDF-olvasás ugyanazt a lemezt használja; a tárolt útvonalak változatlanok.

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
