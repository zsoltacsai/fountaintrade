# Saját számlázó és országmodulok – terv

Állapot: **jóváhagyott irány, 2026-12-13; az OI0a (szerződések, PR #232) elkészült, az OI0b Invoicing-specifikus része (jogosultságok, NAV-környezetek, szoftverkonfiguráció) elkészült és átnézésre vár; a korlátkulcsokat a D29 (#238, #239) vette fel, a modulok csomagba sorolása (SZ7) az OI1, OI6 és az amerikai modul szeletével jön, a többi szelet nem indult**; a `modules/InvoicingOwn/`, a `modules/InvoicingHu/` és a `modules/InvoicingUs/` mappa még nem létezik. A Tulajdonos elfogadta az architektúrát (TD1), az országmodul-kötöttséget (TD2), az ütemezést (TD3), a szűk magyar hatókört (TD8) és a csomagirányt (TD24); az OI0a és az OI0b indulhat, minden flag mögött. A döntések: [`owner-decisions.md`](owner-decisions.md) elejének táblája. Eredeti állapot: tervezet, 2026-12-12; a `modules/InvoicingOwn/`, a `modules/InvoicingHu/` és a `modules/InvoicingUs/` mappa nem létezik. A megvalósítás a [`slices.md`](slices.md) szeletei (OI0a, OI0b, OI1…OI20) szerint jön, külön PR-okban. A tulajdonosi döntések listája: [`owner-decisions.md`](owner-decisions.md) (TD1…TD35). A modul-dokumentáció váza: [`details.md`](details.md). A `Contracts`, a közös események, a Core, a `module.json` formátuma és más modulok szerződéseinek változtatása az Architekt hatáskörébe tartozik; a 4.6 pont gyűjti a szerződés-igényeket (SZ1…SZ12).

Az igény (a Tulajdonostól, 2026-12-12): (1) a platform saját számlázóként is működjön; (2) a NAV-adatkapcsolat magyar sajátosság, ezért a rendszer **hivatalosan csak ott számlázó, ahol van hozzá országmodul** (pl. `invoicing-hu`); (3) ahol a törvény nem ilyen szigorú (pl. USA), a helyi sajátosságoknak megfelelő PDF bizonylat állítható ki országprofil szerint, és a rendszer nem állítja, hogy adóhatósági bejelentés történik, ahol nincs; (4) a számla letölthető (PDF) és a rendszeren keresztül e-mailben kiküldhető (Resend, kézbesítési állapot, újraküldés, audit).

Jelölések: **ellenőrzött** = a tár adott fájljában vagy a megnevezett hivatalos forrásban utánanéztem; **mérendő** = a NAV tesztkörnyezetében vagy próbafiókon kell megmérni (13. pont); **megerősítendő** = jogi, adózási vagy könyvelői kérdés, amelyet ügynök nem dönt el (a válaszok a pilotig nem lesznek meg, ezért a funkció flag mögött marad); **szerződés-igény** = az Architekt hatáskörébe tartozó változtatás; **javaslat** = felülírható alapértelmezés, a döntés a Tulajdonosé. A hivatalos források listája a 17. pontban van (F1…F11); ahol egy állítás mellett nincs forrásjel, ott az a terv saját tervezési döntése.

## 1. Összefoglaló

- A saját számlázó **új szolgáltató-adapter** (`invoicing-own` modul, szolgáltató-kód `own`) a meglévő `Invoicing\Contracts\InvoiceProvider` szerződés mögött. A mag (`IssueInvoice`, `uncertain` foglalás, egyeztetés) nem változik; a Billingo és a Számlázz.hu adapter mellett ez a harmadik választható kibocsátó. Bérlőnként továbbra is egy aktív szolgáltató van.
- Az országfüggő rész **országmodul** (`invoicing-hu`, `invoicing-us`), amely az Invoicing mag új `Contracts\Country` felületét valósítja meg: kötelező mezők ellenőrzése, kötelező szövegek, PDF-sablon, sorszámozási szabály, pénznem- és árfolyamszabály, és ha az országban van, az adóhatósági adatszolgáltatás. A saját számlázó **csak olyan bérlőnek választható, akinek az országához (az eladó országa) van regisztrált országprofil**; profil nélkül a kiállítás fail-closed.
- Két biztosítási szint van: **adóhatósági adatszolgáltatással** (HU: NAV Online Számla 3.0) és **csak bizonylat** (US: PDF, bejelentés nélkül). A felület, a PDF és a súgó a szintnek megfelelően fogalmaz; a „csak bizonylat” szinten sehol nem szerepel adóhatósági beküldésre utaló állítás.
- A kiállított bizonylat **változtathatatlan** rekord (kanonikus adat + lenyomat + egyszer renderelt PDF); javítás csak módosító vagy sztornó bizonylattal. A sorszám a bizonylattal egy tranzakcióban keletkezik, ezért hézag és ismétlés nem jöhet létre.
- A NAV-beküldés a kiállítás után azonnal, emberi beavatkozás nélkül, sorfeladatból megy; a bérlőnkénti technikai felhasználó és a kulcsok titkosítva, környezetenként (teszt/éles) külön tárolódnak és rotálhatók. Az éles NAV külön flag és tulajdonosi jóváhagyás mögött van.
- A letöltés és az e-mail-küldés az Invoicing magba kerül (szolgáltatófüggetlen: a Billingo-PDF is küldhető); a kézbesítési állapot a Resend webhookjából jön, Core-szerződésen át.
- **Minden flag alapból KI.** A pilot számlakiállítás nélkül fut (D16); ez a terv ezt nem változtatja meg.

## 2. Célok, nem-célok, szóhasználat

### 2.1 Célok

1. Saját kibocsátás a szolgáltatói szerződés mögött, a mag módosítása nélkül (a szükséges bővítések additív szerződés-igények).
2. Országmodul-szerződés, amelyre a magyar (NAV) és az amerikai (csak bizonylat) profil ráépül, és amelyre később más ország (pl. RO, SK, AT) is felvehető a mag változtatása nélkül.
3. Hézag- és ismétlésmentes sorszámozás, változtathatatlan kiállított bizonylat, módosító és sztornó lánc.
4. NAV Online Számla 3.0 kibocsátói adatszolgáltatás teljes folyamata: `tokenExchange`, `manageInvoice`, `queryTransactionStatus`, elveszett tranzakció kezelése, hibák, újraküldés, felfüggesztés, határidő-figyelés.
5. Országonkénti PDF-sablon egy közös motorral; magyar kötelező adattartalom; USA-profil forgalmi adóval.
6. Letöltés és e-mail-küldés jogosultsággal, naplózással, kézbesítési állapottal és újraküldéssel.
7. A D27 (kulcsonkénti ÁFA-kerekítés) és a D28 (PDF-megőrzés) változatlan érvényesülése a saját számlázóra.

### 2.2 Nem-célok

- **Nyugta, eNyugta, pénztárgép:** a nyugtázás a POS és a `ReceiptData` modul dolga (a döntés: egyszerű nyugtázás, nincs e-pénztárgép); a saját számlázó nyugtát nem állít ki.
- **A Billingo- és a Számlázz.hu-adapter kiváltása (a Tulajdonos döntése, 2026-12-17):** a saját számlázó mérföldkő platform-szintű élesítésével (`invoicing.own-invoicer-live`) mindkettő mindenhol teljesen rejtett a felhasználói felületen, és új kapcsolatot sem lehet létrehozni vagy választani (szerveroldali tiltás). Csak a platform admin bírálhatja felül (`invoicing.legacy-providers-visible`, platformra vagy bérlői kivételként); bérlői admin nem. A kód, a modulok, a tesztek és az adatok maradnak; a meglévő kapcsolat kiállítása, sztornója és PDF-je nem törik el. Részletek: `docs/modules/Invoicing/details.md`, „Régi szolgáltatók elrejtése”.
- **Bejövő számlák:** az `invoicing-nav-incoming` modul dolga, változatlan.
- **Adómotor:** a rendszer nem számol amerikai forgalmi adót joghatóság szerint, nem dönt adókötelezettségről (nexus), és nem ad adótanácsot; az USA-profilban az adó mértékét a bérlő adja meg.
- **Kötelező e-számlázási (clearance) rendszerek** (pl. IT SDI, PL KSeF, RO e-Factura): a szerződés úgy készül, hogy később ráilleszthető legyen, de ez a terv nem tartalmazza.
- **Előleg- és végszámla, gyűjtőszámla, önszámlázás, különbözeti adózás, új közlekedési eszköz, jövedéki és termékdíj-adatok, közösségi és export ügyletek:** az első kiadás hatókörén kívül (6.2 pont); a profil ezeket elutasítja, nem találgat.
- **Elektronikus aláírás, időbélyeg, EDI:** nincs; az elektronikus számla hitelességét az adatszolgáltatásba tett lenyomat támogatja (7.6 pont, megerősítendő).
- **Az 1/2018. (VI. 29.) ITM rendelet szerinti archiválás szolgáltatásként:** a D28 elve marad (a megőrzési kötelezettség a kiállítóé).

### 2.3 Szóhasználat (hu / en, a kód és a fordítási kulcsok alapja)

| Magyar | Angol (kód) | Jelentés |
|---|---|---|
| saját számlázó | own invoicer (`own`) | a platform saját kibocsátó adaptere |
| országmodul | country module | egy ország számlázási szabályait megvalósító modul |
| országprofil | country profile | az országmodul által regisztrált szabálykészlet |
| biztosítási szint | assurance level | adóhatósági adatszolgáltatással / csak bizonylat |
| számlatömb | number series | egy folyamatos sorszámtartomány |
| bizonylat | document | kiállított, változtathatatlan számla vagy azzal egy tekintet alá eső okirat |
| adatszolgáltatás | tax report | a bizonylat adatainak beküldése az adóhatóságnak |
| kézbesítés | delivery | a PDF eljuttatása a vevőhöz (e-mail) |

## 3. Kiindulás: mi van a tárban (ellenőrzött tények)

1. **Szolgáltatói szerződés:** `modules/Invoicing/src/Contracts/InvoiceProvider.php` (`code`, `configurationRules`, `isAsync`, `issue`, `enqueue`, `supportsOperation`, `requestModification`, `requestStorno`, `reconcile`, `testConnection`, `fetchPdf`), mellette `InvoiceProviderPreflight` (`isLocallyReady`, fail-closed), `InvoiceProviderDerivedReconciliation`, `InvoiceProviderRegistry`, `InvoiceProviderSettingsDirectory`, `InvoiceProviderCredentials`, `InvoiceProviderResult`, `InvoiceProviderRejected`. A mag a műveletet előbb `uncertain` állapotban foglalja, a szolgáltatói hívás tranzakción kívül fut, bizonytalan kimenetnél egyeztet (`ReconcileInvoiceProviderOperation`).
2. **Adaptermodul mintája:** `modules/InvoicingBillingo/module.json`: `provides: ["invoice-provider"]`, saját flag (`invoicing-billingo.provider`), a kiállítás külön konfigurációs kapcsoló mögött (alapból KI).
3. **Számlaadat:** `InvoiceData` (vevő neve, adószáma, címe; pénznem; nettó/ÁFA/bruttó; teljesítés, határidő, fizetési mód, nyelv; `InvoiceType`: `Normal`, `Modification`, `Storno`; `InvoiceSellerSnapshot`), `InvoiceLineData` (`vatRateBasisPoints`, `vatRateCode`, `VatTreatment`). **Nincs** benne: a vevő e-mail-címe, a vevő adóalanyisága (belföldi adóalany / egyéb / magánszemély), közösségi adószám, árfolyam, megjelenési forma (papír/elektronikus), pénzforgalmi elszámolás jelzése.
4. **D27:** `DraftInvoices::allocateVatPerRate`: az ÁFA kulcsonként (`vat_rate_bp` + `vat_rate_code`) egyszer kerekítve, a sorok közt legnagyobb maradékkal elosztva; a számla végösszege a mérvadó.
5. **D28:** `InvoicePdfArchive` (privát S3, `tenants/{tenant}/invoices/{id}/{sha256}.pdf`, a platform-bérlőé külön előtagon), `InvoicePdfLocation`, `ExpiredInvoicePdfPruner`, `ExpiredTenantInvoicePdfPruner`, jogi tartás, üzemeltetői ZIP-export. Az `InvoicePdfArchive` az `Invoices\` névtérben van, nem szerződés.
6. **Fejlesztői sorszám:** `invoicing_number_series` (`FT-{tenant}-{év}`), csak `local`/`testing` környezetben; nem jogi sorszámozás.
7. **NAV a tárban:** `InvoicingNavIncoming\Services\NavOnlineInvoiceTokenExchange` (csak `tokenExchange` próba a tesztkörnyezet felé: SHA-512 jelszó-lenyomat, SHA3-512 kérés-aláírás, AES-128-ECB tokenfejtés), a szoftveradatok a `config/invoicing-nav-incoming.php`-ban (`softwareId` alapérték: `FOUNTAINTRADE-2000`, 18 karakter); `Invoicing\Contracts\NavTechnicalUserCredentials` és `NavTechnicalUserSettingsDirectory` (bérlőnként **egy** készlet: `login`, `password`, `tax_number`, `signing_key`, `exchange_key`, `encrypted:array`); a `ReceiptData` modul NAV-mintái (`NavReceiptEndpoint` hoszt-őr, kimenet-osztályok, idempotens beküldés, határidő-figyelő). **Nincs:** `manageInvoice`, `queryTransactionStatus`, számla-XML, környezetenkénti (teszt/éles) kulcskészlet.
8. **Core:** `Countries\CountryRepository` (`CapabilityLevel`: HU `full`, a többi, köztük US `commercial`), `Vat\VatCalculator` és `VatRateResolver` (HU kulcsok: `standard` 27%, `reduced_1` 18%, `reduced_2` 5%, `zero`, `aam`, `tam`; US: `exempt`), `Money`, `Entitlements` (`hasModule`, `canUseFeature`, `limit`), `Features\FeatureFlags`, `Audit\AuditLog`, `Queue\QueueName` (`invoicing`, `mail`), `Tenancy\TenantInvoiceProfileDirectory`, `Tenancy\TaxpayerLookup`.
9. **Levélküldés:** `app/Mail/Resend/` (saját szállító a Resend API-ra, `Idempotency-Key`, a `mail` soron 6 kísérlet); a szállító a Resend válaszának `id`-jét nem adja tovább a hívónak, webhook-fogadó nincs, kézbesítési állapot nincs. Élesben a küldés nincs kipróbálva ([`docs/operations/email.md`](../../../operations/email.md)).
10. **PDF-motor nincs a tárban** (a `composer.json`-ban nincs PDF-könyvtár; a Billingo-PDF a szolgáltatótól jön).
11. **Árfolyam:** nincs `exchange-rates` modul (a `PlanSeeder` hivatkozik rá, a mappa nem létezik); a külföldi pénznemű számla forintos ÁFÁja nincs megvalósítva.
12. **Csomagok:** a saját számlázó (az `invoicing` modul és az `invoicing.single-provider` funkció) a TD24 szerint minden csomagban jár, csomagonként havi kerettel (SZ7); az `invoicing-nav-incoming` az Üzlettől. Az elfogadott csomagszerkezetet és árakat (Kezdő 5 990 Ft, Üzlet 12 990 Ft, Prémium 24 990 Ft nettó/hó, Vállalati egyedi, 30 napos próba) a [D29](../../../operations/owner-decisions.md) rögzíti; a Core `PlanSeeder` és a `2026_12_23_100000_apply_d29_plan_structure_to_core_plans` migráció már ezeket adja (a régi `start` csomag nem nyilvános). A régi 7 990 és 14 990 Ft-os árak elavultak. Az árjegyzék frissítése nem ennek a tervnek a része, a 9.2 pont javaslata a D29 csomagjaira épül; a D29 a számlázó funkció csomagbesorolását nyitva hagyta, erre a TD24 ad javaslatot.
13. **A terv 2026-12-01-i szövege ellentmondott az igénynek, a Tulajdonos a felosztást módosította (TD1, 2026-12-13):** a [`fountaintrade-plan.md`](../../../fountaintrade-plan.md) 2026-12-01-i Architekt-döntése szerint „az `invoice-provider` képesség nem tartalmazhat NAV Online Számla modult”, a NAV-adatszolgáltatás külön `Invoicing.NavReporting` integráció. Ez a terv ezt úgy oldja fel, hogy a kibocsátó a saját számlázó (`invoicing-own`), a NAV-adatszolgáltatás pedig az országmodul (`invoicing-hu`) része, amely a terv `Invoicing.NavReporting` szerepét veszi át. A terv szövegét ez a döntés-rögzítő `docs:` változtatás már átvezette (új „Döntés (2026-12-13, Tulajdonos)” bejegyzés, a hivatkozó helyek igazítva); az OI0a ezt nem ismétli.

## 4. Architektúra

### 4.1 Modulok és felelősség

| Modul | Mappa, csomag | Felelősség | Képesség |
|---|---|---|---|
| `invoicing` (meglévő mag) | `modules/Invoicing` | piszkozat, szolgáltatói szerződés, kiállítás-vezérlés, PDF-tár (D28), **új:** országprofil-szerződések és -nyilvántartás, letöltés és e-mail-kézbesítés | – |
| `invoicing-own` (új) | `modules/InvoicingOwn`, `fountaintrade/module-invoicing-own` | a saját kibocsátó: számlatömb, sorszám, változtathatatlan bizonylat, PDF-motor, adatszolgáltatási kimenő sor (outbox), beállítás és aktiválás | `invoice-provider` |
| `invoicing-hu` (új) | `modules/InvoicingHu`, `fountaintrade/module-invoicing-hu` | magyar országprofil: kötelező adattartalom, sablon, NAV Online Számla kliens és XML, ellenőrzési adatexport, árfolyamszabály | `invoice-country-profile` |
| `invoicing-us` (új) | `modules/InvoicingUs`, `fountaintrade/module-invoicing-us` | amerikai országprofil: sablon, mezők, forgalmi adó megjelenítése; adatszolgáltatás nincs | `invoice-country-profile` |
| `invoicing-uk` (új) | `modules/InvoicingUk`, `fountaintrade/module-invoicing-uk` | brit országprofil: sablon, mezők, ÁFA megjelenítése; adatszolgáltatás nincs (TD4, 2026-12-17: HU, US, UK, EU) | `invoice-country-profile` |
| `invoicing-billingo`, `invoicing-szamlazz` (meglévő) | változatlan | külső szolgáltató | `invoice-provider` |

Táblaelőtagok: `invoicing_own_`, `invoicing_hu_`; az `invoicing-us` és az `invoicing-uk` modulnak nincs táblája.

### 4.2 Mi Core, mi mag, mi országmodul

| Réteg | Tartalom |
|---|---|
| Core | országok és készültségi szint, ÁFA-törzs és számítás, pénz, csomag és korlát, flagek, audit, sorok, a bérlő számlázási profilja, adószám-lekérdezés szerződése, levélküldés és (új) kézbesítési állapot szerződése |
| Invoicing mag | piszkozat és összegek (D27), szolgáltatói szerződés és kiállítás-vezérlés, PDF-tár és megőrzés (D28), országprofil-szerződés és -nyilvántartás, letöltés, e-mail-kézbesítés és annak naplója |
| `invoicing-own` | minden, ami **országtól független** a saját kibocsátásban: sorszám-kiosztás mechanikája, bizonylat lezárása és lenyomata, PDF-renderelés motorja, a beküldések ütemezése és állapotgépe |
| országmodul | minden, ami **országfüggő**: mely mezők kötelezők, mely szöveg kötelező, a sablon, a sorszám formai szabálya, az adó megnevezése és pénzneme, az árfolyam szabálya, az adóhatósági protokoll |

Az ország kiválasztása: az **eladó** (a bérlő `TenantInvoiceProfile.countryCode` mezője) országa dönt, nem a vevőé.

### 4.3 Modulhatárok és tiltott függőségek

```
invoicing-own ──► invoicing (Contracts) ──► core (Contracts)
invoicing-hu  ──► invoicing (Contracts) ──► core (Contracts)
invoicing-us  ──► invoicing (Contracts) ──► core (Contracts)
```

- Az `invoicing-own` **nem függ egyik országmodultól sem**, és az országmodul **nem függ az `invoicing-own`-tól**: mindkettő az Invoicing mag `Contracts\Country` felületén találkozik. Így egy országmodul felvétele vagy eltávolítása nem érinti a kibocsátót, és egy országmodul hibája nem töri a többit.
- Országmodul nem függ másik országmodultól.
- Az `invoicing-billingo` és az `invoicing-szamlazz` nem függ az új modulok egyikétől sem, és viszont.
- A mag nem ismeri név szerint az országokat: csak a nyilvántartást kérdezi.
- Az `invoicing-hu` a NAV technikai felhasználót az Invoicing mag meglévő szerződésén (`NavTechnicalUserSettingsDirectory`) át olvassa; az `invoicing-nav-incoming` modul `Services` névterét **nem** használhatja (a phpat tiltja). A két NAV-kliens összevonása későbbi Architekt-feladat (SZ9).
- Egyik új modul sem hivatkozik az `App\Http` alá; a Resend-webhook fogadása az `app/` rétegben van, a modul Core-eseményt figyel (SZ8).
- A phpat-szabályok (`tests/Architecture/ModuleBoundaries.php`) nem lazulnak; az új modulokra ugyanazok érvényesek.

### 4.4 Az országmodul-szerződés (`Invoicing\Contracts\Country`, szerződés-igény SZ1)

Típusok (javaslat; a végleges alak az Architekté, az OI0 szeletben):

- `InvoiceCountryProfileRegistry`: `find(string $countryCode): ?InvoiceCountryProfile`, `all(): list<InvoiceCountryProfile>`; a `invoice-country-profile` képességű modulok szolgáltatója az `InvoiceCountryProfile::TAG` címkével regisztrál (OI0a). Országonként legfeljebb egy profil; kétszeri regisztráció indulási hiba.
- `InvoiceCountryProfile`:
  - `countryCode(): string`, `version(): string` (a profil szabályverziója; a bizonylat eltárolja);
  - `assurance(): CountryAssurance` (`TaxAuthorityReporting` | `DocumentOnly`);
  - `currencies(): list<string>` és `languages(): list<string>` (mely pénznemben és nyelven állítható ki);
  - `taxCurrency(): ?string` (az a pénznem, amelyben az adót mindig fel kell tüntetni; HU: `HUF`, US: nincs);
  - `numbering(): NumberingRules` (kötelező-e a hézagmentesség, megengedett karakterek és hossz, mely bizonylattípus mely tartományba kerülhet);
  - `validate(DocumentDraft $draft): list<ProfileViolation>` (a kötelező adattartalom és a hatókör ellenőrzése; nem üres lista esetén a kiállítás elutasítva, mezőszintű hibakóddal);
  - `legalTexts(DocumentDraft $draft): list<LegalText>` (a bizonylatra kötelezően kerülő szövegek, pl. mentesség hivatkozása);
  - `template(): PdfTemplate` (a sablon azonosítója és verziója, a címkék fordítási kulcsai);
  - `vatCodes(): list<string>` (a profil első hatókörébe tartozó `vat_rate_code` értékek; HU: `standard`, `reduced_1`, `reduced_2`, `aam`; az OI0a `VatTreatmentCatalog`-ja ezekre szűkít);
  - `readiness(int $tenantId): list<ReadinessIssue>` (helyi, hálózat nélküli ellenőrzés: pl. megvan-e az igazolt technikai felhasználó; a kiállítás előtti kapu ezt hívja);
  - `reporter(): ?TaxAuthorityReporter` (csak `TaxAuthorityReporting` szinten nem null);
  - `disclosure(): CountryDisclosure` (fordítási kulcsok: mit végez el a rendszer az országban és mit nem; a felület, a súgó és a PDF lábléce ebből dolgozik).
- `TaxAuthorityReporter`: `submit(IssuedDocumentData $document): TaxReportReceipt`, `check(TaxReportReceipt $receipt): TaxReportOutcome`, `recover(IssuedDocumentData $document, CarbonImmutable $sentAt): ?TaxReportReceipt` (elveszett válasz után). A kimenet zárt halmaz: `Accepted`, `AcceptedWithWarnings`, `Rejected` (adat hibás, a bizonylatot javítani kell), `RetryLater` (átmeneti vagy hatósági oldali hiba), `Halted` (a bérlő beállítása hibás, emberi lépés kell).
- `IssuedDocumentData`, `DocumentDraft`: az országmodulnak átadott, csak olvasható adat (eladó- és vevő-pillanatkép, tételek, ÁFA-összesítő, pénznem és árfolyam, dátumok, hivatkozás az eredeti bizonylatra, PDF-lenyomatok).
- `TaxReportingStatusDirectory` (olvasó szerződés a felületnek és a riportoknak): `forInvoice(int $invoiceId): ?TaxReportingStatus`.

A szerződéshez **szerződéses tesztkészlet** jár (elvont `AbstractCountryProfileContract`; az OI0a-ban a név nem végződik `Test`-re, mert a PHPUnit az elvont `…Test` osztályra figyelmeztetést ad), amelyet minden országmodul tesztje örököl; a `invoicing-own` tesztjei hamis profillal (`FakeCountryProfile`, `FakeTaxAuthorityReporter`) futnak.

### 4.5 A saját számlázó a szolgáltatói szerződés mögött

| Szerződés-művelet | A saját számlázó viselkedése |
|---|---|
| `code()` | `own` |
| `configurationRules()` | üres (nincs külső hitelesítő adat); a beállítás a saját tábláiban van |
| `isAsync()` | `false`: a kiállítás helyi, szinkron művelet |
| `InvoiceProviderPreflight::isLocallyReady` | igaz, ha: a `invoicing-own.provider` flag él, a kiállítási kapcsoló be van kapcsolva, a bérlő aktiválta a saját számlázót, van országprofil az eladó országához, a profil `readiness()` listája üres, van nyitott számlatömb, és az adatszolgáltatás nincs felfüggesztve (7.8 pont) |
| `issue()` | profil-ellenőrzés → egy tranzakcióban sorszám-kiosztás és bizonylat-beszúrás (`operation_key` egyedi) → PDF renderelés és tárolás → adatszolgáltatási sor felvétele → `Issued` a sorszámmal. Ha az `operation_key`-hez már van bizonylat, azt adja vissza (nem oszt új sorszámot) |
| `reconcile()` | az `operation_key` szerinti bizonylatot adja vissza (`Issued`); ha a bizonylatnak még nincs fájlsora, **folytatja az első renderelést** (5.3 pont: ez nem újrarenderelés); ha nincs ilyen bizonylat, `InvoiceProviderRejected` (biztosan nem jött létre) |
| `requestModification()`, `requestStorno()` | új bizonylat saját sorszámmal, hivatkozással az eredetire (5.4 pont); a `supportsOperation` csak akkor igaz, ha a profil az adott műveletet támogatja |
| `InvoiceProviderDerivedReconciliation::reconcileDerived` | az eredeti bizonylat és a művelet-kulcs alapján adja vissza a származtatott bizonylatot |
| `testConnection()` | a profil `readiness()` ellenőrzése, és ha van `reporter`, egy hitelesítési próba (HU: `tokenExchange`) |
| `fetchPdf()` | a tárolt PDF bájtjai; **soha nem renderel**, sem először, sem újra; amíg a bizonylatnak nincs fájlsora, `null`-t ad (a letöltés és az e-mail „a PDF készül” állapotot mutat) |

Következmény: a mag `uncertain` mechanizmusa a saját számlázónál is érvényes. Ha a folyamat a sorszám-kiosztás után, de az eredmény visszaírása előtt megszakad, a számla `uncertain` marad, és az egyeztetés a létező bizonylatot veszi át; a sorszám nem vész el és nem ismétlődik.

A kiállítás **dátuma a lezárás napja** az országprofil időzónájában (HU: `Europe/Budapest`); múltbeli vagy jövőbeli keltezés nincs. A számlázó programmal készített számla abban az időpontban minősül kiállítottnak, amikor a program az adatait lezárja (F2, 8. § (6)).

### 4.6 Szerződés-igények (Architekt)

| # | Igény | Hol | Miért |
|---|---|---|---|
| SZ1 | `Invoicing\Contracts\Country\*` (4.4) és a nyilvántartás megvalósítása; a `invoice-country-profile` képesség a `module.json` `provides` értékei közt | Invoicing, `docs/module-system.md` | az országmodul-architektúra alapja |
| SZ2 | `InvoiceData` és a piszkozat additív mezői: vevő e-mail-címe (nem része a jogi pillanatképnek), vevő adóalanyisága (`domestic_taxpayer` / `other` / `private_person`), közösségi adószám, megjelenési forma (`electronic` / `paper`), árfolyam és forrása, pénzforgalmi elszámolás jelzése | Invoicing | a NAV-adattartalom és az e-mail-küldés feltétele |
| SZ3 | `Contracts\InvoicePdfStore` (`store(int $invoiceId, string $bytes): StoredPdf`, `contents(int $invoiceId): ?string`), az `InvoicePdfArchive` szerződéses felülete | Invoicing | a saját PDF egyetlen helyen, a D28 szabályai alatt tárolódjon |
| SZ4 | országonként érvényesített adókezelési katalógus a `vat_rate_code` értékeihez (a meglévő nyitott feladat), a NAV `vatRate` választási ágaira leképezhetően | Core/Invoicing | a kulcs százalékából következtetni tilos (2026-12-02-i döntés) |
| SZ5 | a NAV technikai felhasználó **környezetenkénti** tárolása (`test` / `production`) és rotációs metaadat (mikor változott, mikor igazolt utoljára); megfontolandó a jelszó helyett a SHA-512 lenyomat tárolása | Invoicing (`NavTechnicalUserSettingsDirectory`) | a teszt- és az éles regisztráció nem felcserélhető (F3) |
| SZ6 | közös NAV-szoftverazonosító konfiguráció (`softwareId`, név, verzió, fejlesztő neve és élő e-mail-címe, országkód, adószám) az Invoicing magban, a `config/invoicing-nav-incoming.php` értékeinek kiváltásával | Invoicing, InvoicingNavIncoming | ugyanaz a szoftverpéldány ugyanazt az azonosítót küldje (F3 1.3.3); a mai értékek a belső nevet viszik ki (TD12) |
| SZ7 | csomag: az `invoicing-own`, `invoicing-hu`, `invoicing-us` modul minden csomagban; korlátkulcsok (`own_invoices_per_month`, `invoice_emails_per_month`); adatmigráció a már telepített csomagsorokra (**elkészült, 2026-12-18**) | Core (`PlanSeeder`) | 9.2 pont, TD24, TD39 |
| SZ8 | Core levél-szerződés kézbesítési állapottal: küldés hivatkozással (a szolgáltató üzenetazonosítója visszaadva), aláírás-ellenőrzött webhook-fogadó az `app/` rétegben, `MailDeliveryStatusChanged` esemény, tiltólista-olvasó | Core, `app/Mail/Resend` | a modul nem érheti el az `app/` réteget; 8. pont |
| SZ9 | a NAV Online Számla kérés-aláíró és kliens közös helye (ma az `invoicing-nav-incoming` `Services` névterében van egy része) | Invoicing / InvoicingHu | kódismétlés elkerülése; nem blokkol |
| SZ10 | árfolyamforrás szerződése (`ExchangeRateSource`: adott napra érvényes hivatalos árfolyam, forrásmegjelöléssel), vagy a tervezett `exchange-rates` modul | Core vagy új modul | a külföldi pénznemű számla forintos ÁFÁja (6.5 pont); OI16 blokkoló |
| SZ11 | jogosultságok: `invoicing.invoices.issue`, `invoicing.invoices.send`, `invoicing.own.manage`, `invoicing.tax-reporting.view` (9.1 pont) és a szerepkör-mátrix | Invoicing, `docs/permissions.md` | a kiállítás, a küldés és a beállítás külön jog legyen |
| SZ12 | a Billing platformszámláinak kiállítása a saját számlázóval (a B9 `PlatformInvoiceIssuer` mögé) | Billing, Invoicing | későbbi szelet, TD32 |

## 5. Adatmodell

Minden tábla `tenant_id`-t hordoz, a modellek `BelongsToTenant` traittel és globális scope-pal; a sorfeladatok bérlő-kontextust visznek (`ft-tenancy`). Minden új táblához kötelező a bérlő-elkülönítési teszt. Migráció csak a saját modulban, csak bővítő (expand); szűkítő (contract) migráció ebben a tervben nincs.

### 5.1 `invoicing-own` táblái

| Tábla | Fő mezők | Megjegyzés |
|---|---|---|
| `invoicing_own_settings` | `tenant_id` (egyedi), `profile_country_code`, `activated_at`, `activated_by`, `default_series_id`, `default_appearance`, `branding` (JSON: logó útvonala, lábléc-szöveg), `issuance_blocked_at`, `issuance_block_reason` | az aktiválás auditált; a logó privát S3-on, típus- és méretellenőrzéssel |
| `invoicing_own_series` | `tenant_id`, `code`, `prefix`, `pattern`, `year` (nullable), `next_sequence`, `last_issued_date`, `opened_at`, `closed_at`; egyedi `(tenant_id, prefix)` | a `next_sequence` csak a bizonylat-beszúrással együtt nő |
| `invoicing_own_documents` | `tenant_id`, `invoice_id` (kompozit FK az `invoicing_invoices`-ra), `series_id`, `sequence_number`, `document_number`, `operation_key`, `type`, `original_document_id`, `modification_index`, `profile_country_code`, `profile_version`, `template_version`, `renderer`, `renderer_version`, `issued_at` (UTC), `invoice_date`, `fulfillment_date`, `due_date`, `payment_method`, `appearance`, `currency_code`, `exchange_rate` `decimal(14,6)`, `exchange_rate_source`, `exchange_rate_date`, `net_total`, `tax_total`, `gross_total`, `tax_total_tax_currency`, `payload` (JSON: eladó- és vevő-pillanatkép, tételek, adóösszesítő, kötelező szövegek), `payload_sha256`, `anonymized_at`; egyedi `(tenant_id, document_number)`, `(tenant_id, operation_key)`, `(tenant_id, series_id, sequence_number)` | **csak beszúrás**; `updated_at` nincs |
| `invoicing_own_document_files` | `tenant_id`, `document_id` (egyedi), `sha256`, `sha3_512`, `bytes`, `rendered_at`, `renderer`, `renderer_version` | bizonylatonként legfeljebb egy sor (egyedi `document_id`), csak beszúrás; az útvonal a mag PDF-tárában van; a `renderer_version` a ténylegesen használt verzió |
| `invoicing_own_tax_reports` | `tenant_id`, `document_id` (egyedi), `country_code`, `status`, `attempts`, `next_attempt_at`, `due_at`, `first_sent_at`, `accepted_at`, `last_outcome_code`, `external_reference`, `depends_on_report_id` | a beküldés kimenő sora és állapotgépe (7.5 pont); `DocumentOnly` profilnál nem keletkezik sor |

### 5.1.1 `invoicing-hu` táblái

| Tábla | Fő mezők | Megjegyzés |
|---|---|---|
| `invoicing_hu_nav_transactions` | `tenant_id`, `environment`, `operation`, `request_id` (egyedi), `transaction_id`, `status`, `payload_sha256`, `payload_path`, `sent_at`, `attempts`, `last_error_code` | egy NAV-kérés; a boríték (jelszó-lenyomat, aláírás, token) nem tárolódik |
| `invoicing_hu_nav_transaction_items` | `tenant_id`, `transaction_id`, `index` (1–100), `tax_report_id`, `invoice_operation`, `invoice_status`, `result`, `messages` (JSON: kód, mutató; személyes adat nélkül); egyedi `(transaction_id, index)` | tételenkénti eredmény; az első kiadásban kérésenként egy tétel |

Az `invoicing-us` modulnak nincs táblája. A kézbesítés táblái a magban vannak (8.4 pont).

### 5.2 Sorszámozás és hézagmentesség

- A számlázó programnak **kihagyás és ismétlés nélküli, folyamatos sorszámozást** kell biztosítania (F2, 8. § (1) a)); a számla sorszáma a számlát kétséget kizáróan azonosítja (F1, 169. § b)).
- Megvalósítás: a kiállítás tranzakciója zárolja a számlatömb sorát (`SELECT … FOR UPDATE`), kiolvassa a `next_sequence` értéket, beszúrja a bizonylatot a sorszámmal, majd növeli a számlálót; a három lépés együtt véglegesül vagy együtt gördül vissza. Adatbázis-szekvencia vagy `AUTO_INCREMENT` nem használható (visszagörgetéskor lyukat hagy). A `(tenant_id, series_id, sequence_number)` egyedi index a második védvonal.
- A dátum-monotonitás: a kiállítás elutasítva, ha a mai nap (a profil időzónájában) korábbi, mint a tömb `last_issued_date` értéke (óraállítás elleni védelem); a hibát az üzemeltetés kapja, nem oldható fel felülírással.
- A sorszám formája: `{prefix}-{év}-{sorszám, 6 jegy}` (javaslat, TD9). A NAV-sémában a számlaszám nem üres, legfeljebb 50 karakteres szöveg (a technikai érvénytelenítés hivatkozásának típusa `SimpleText50NotBlankType`, F3 2.4); a megengedett karakterkészlet **mérendő**.
- Az évenkénti újrakezdés (új tömb az évszámmal az előtagban) bevett gyakorlat, de a megengedettsége **megerősítendő** (TD9). Év közbeni előtag-váltás új tömböt nyit; a lezárt tömb nem nyitható újra.
- Külön tartomány kell a nem magyar adószám alatt kibocsátott számláknak (F2, 8. § (2)); az első kiadás ilyet nem támogat (a profil elutasítja).
- Számla és módosító/sztornó bizonylat **ugyanabba a tömbbe** kerül az első kiadásban (egy tömb bérlőnként); több párhuzamos tömb (pl. telephelyenként) későbbi bővítés, megengedettsége megerősítendő.
- **Ütközés a korábbi szolgáltatóval:** ha a bérlő korábban Billingóval vagy Számlázz.hu-val számlázott, a NAV-nál már szerepelnek sorszámai. Az aktiválás a tömb előtagját egyedinek kéri, és az első kiállítás előtt a profil ellenőrizheti, hogy a tervezett első sorszám nem szerepel-e már a NAV-nál (`queryInvoiceCheck`, mérendő: M9).
- A `FT-{tenant}-{év}` fejlesztői számozó (`invoicing_number_series`) érintetlen marad, továbbra is csak `local`/`testing` környezetben él; a saját számlázó nem használja.

### 5.3 A kiállított bizonylat változtathatatlan

- Az `invoicing_own_documents` és az `invoicing_own_document_files` modellje a `saving` és a `deleting` eseményben kivételt dob létező rekordra; frissítő és törlő kód nincs. A `payload_sha256` a kanonikus (kulcsrendezett, tömör) JSON lenyomata; az `ft:invoicing-own:verify` parancs újraszámolja és a PDF tárolt lenyomatát is ellenőrzi.
- **A PDF egyszer készül, és ez mit jelent.** A renderelés a sorszámot kiosztó tranzakción kívül fut (12. pont), ezért a bizonylat rövid ideig létezhet fájlsor nélkül. Két állapot van: *nincs fájlsor* (a PDF még senkinek nem létezik) és *van fájlsor* (a tárolt bájtok az eredeti, végleges). A „soha nem renderel újra” szabály a második állapotra vonatkozik: meglévő fájlsorhoz semmilyen kódút nem renderel. A hiányzó PDF pótlása (`reconcile()`, illetve az `ft:invoicing-own:complete-pdf` ütemezett parancs) az **első renderelési kísérlet folytatása**, nem újrarenderelés. A garanciák:
  1. **Azonos bemenet:** a pótlás kizárólag a bizonylat lezárt `payload`-jából dolgozik (előtte ellenőrzi a `payload_sha256`-ot), a bizonylat sorában a kiállításkor rögzített `profile_version`, `template_version`, `renderer` és `renderer_version` szerint. A piszkozatot, a bérlő aktuális beállításait és az aktuális időt nem olvassa; a PDF metaadata az `issued_at`-ből származik. A sablonverziók a kódban megmaradnak (kiadott sablont nem írunk át, csak újat veszünk fel).
  2. **Azonos renderelő:** ha a futó renderelő neve vagy verziója eltér a bizonylat sorában rögzítettől (a két kísérlet közé kiadás esett), a pótlás **nem renderel csendben**: a bizonylat függő PDF-ű marad (`pdf_pending`: származtatott állapot, azt jelenti, hogy nincs fájlsor; a bizonylat sorában nem tárolódik), riasztás megy, és a pótlás csak rögzített, auditált üzemeltetői jóváhagyással futhat le a futó verzióval; a fájlsor ekkor a ténylegesen használt verziót rögzíti. Ezért a renderelő könyvtár verzióját emelő kiadás előtt a függő PDF-ek száma nulla kell legyen (kiadási ellenőrzés, 14. pont). A könyvtár régi verziója a kiadás után nem tartható meg, ezért itt a bájtra azonos kimenetet a terv nem állítja; a jogi tartalom a lezárt `payload`-ból és a rögzített sablonverzióból így is azonos.
  3. **Senki nem látott korábbi változatot:** fájlsor nélkül a `fetchPdf()` `null`, a letöltés és az e-mail-küldés elutasít, és az adatszolgáltatási sor nem jön létre (a NAV-nak küldött `electronicInvoiceHash` a tárolt fájl lenyomata, 7.9 pont). Így a pótlás előtt a bizonylatnak nem létezik kiadott PDF-je, amelytől a pótolt eltérhetne.
  4. **Egy nyertes:** a pótlás a bizonylat sorát zárolja (`SELECT … FOR UPDATE`), és a zárolás alatt újra megnézi a fájlsort; az egyedi `document_id` második védvonal. A tárolás sorrendje: feltöltés a lenyomatot tartalmazó kulcsra, utána a fájlsor beszúrása; a vesztes kísérlet feltöltött objektumát a takarító törli. Félbemaradt feltöltés fájlsor nélkül nem számít PDF-nek.
  5. **Megfigyelhető:** a `pdf_pending` bizonylatok száma és legrégebbi kora mérőszám, 15 percnél régebbi függő PDF riasztás (10. pont).
- A mag `invoicing_invoices` sora a felület és a riportok nézete; a **jogi rekord a bizonylat** (`payload`). Kiállítás után a mag sorát az `own` szolgáltatónál sem a szerkesztés, sem a `RevertRejectedInvoice` nem írhatja felül (a saját számlázó `InvoiceProviderRejected`-et csak akkor ad, ha bizonylat biztosan nem jött létre).
- Egyetlen kivétel: a megőrzési idő lejárta utáni anonimizálás (a meglévő `ExpiredInvoiceAnonymizer` mintájára) a vevő-pillanatképet üríti a `payload`-ban, beállítja az `anonymized_at` mezőt, és auditot ír; ettől a lenyomat szándékosan eltér. Ez külön, naplózott kódút, nem általános frissítés.
- Piszkozat törölhető és szerkeszthető, ahogy ma; sorszámot csak kiállítás kap.
- Próba- és előnézet: a piszkozat PDF-előnézete vízjellel („PISZKOZAT – nem számla”) és sorszám nélkül készül, nem tárolódik, nem küldhető.

### 5.4 Módosító és sztornó bizonylat

- A számlával egy tekintet alá eső okirat kötelező adattartalma: a kibocsátás kelte, a sorszám, hivatkozás a módosított számlára, a módosítással érintett adat megnevezése, a módosítás természete és számszerű hatása (F1, 170. § (1)); egyebekben a számlára vonatkozó szabályok érvényesek (F1, 170. § (2)).
- **Sztornó:** az eredeti sorok pontos negatívja (a mag mai viselkedése), egy eredetihez legfeljebb egy sztornó; saját sorszám ugyanabból a tömbből; `original_document_id` és `modification_index`.
- **Módosító:** a mag ma teljes javított tételsort tárol; a bizonylat `payload`-ja az eredetihez képesti **különbözetet** is rögzíti (melyik sor változott, mivel), mert a NAV-adatszolgáltatás a változást kéri (F3 2.5.2–2.5.7). A módosító okirat maga nem módosítható: a következő módosítás is az eredeti számlára hivatkozik, növekvő `modification_index`-szel (F3 2.5).
- Sztornózott számla nem módosítható; sztornó nem sztornózható (a helyesbítés új számla).
- A módosító és a sztornó az eredeti bizonylat **országprofiljához és pénzneméhez** kötött; az árfolyam módosításkor az eredeti számláé (F3: a módosítás előtti érték kerül az `exchangeRate` mezőbe).
- Szolgáltatóváltás után (pl. `own` → Billingo) a régi saját bizonylatok sztornója és módosítása továbbra is a saját számlázón fut (a mag mai szabálya: az eredeti szolgáltatóhoz kötött).

### 5.5 Tételek, adóbontás, pénznem

- A tételek és az összegek a mag piszkozatából jönnek (D27 szerint számolva); a saját számlázó **nem számol újra**, csak ellenőrzi az invariánsokat: soronként nettó + adó = bruttó, kulcsonként a sorok összege = az összesítő, a fejösszeg = a sorok összege. Eltérésnél a kiállítás elutasítva.
- Az **adóösszesítő kulcsonként** (`vat_rate_bp` + `vat_rate_code`: adóalap, adó, bruttó) a `payload` része és a PDF kötelező blokkja.
- Külföldi pénznemű számlán az áthárított adót forintban is fel kell tüntetni, a 80. § szerinti árfolyammal (F1, 172. §); részletek a 6.5 pontban. Az első kiadás csak a profil adópénznemében (HU: HUF) állít ki; a külföldi pénznem külön szelet (OI16).
- Készpénzes forint-kerekítés (5 forintos) a számlán: **megerősítendő** (TD20); az első kiadás nem kerekít, a fizetendő összeg a bruttó végösszeg.

### 5.6 Pillanatképek és személyes adat

- Eladó: `InvoiceSellerSnapshot` a Core `TenantInvoiceProfileDirectory`-ből (ma is így van); a profil által megkövetelt további eladói adat (pl. pénzforgalmi elszámolás) a kiállításkor fagy be.
- Vevő: név, cím, adószám, adóalanyiság, közösségi adószám a `payload`-ban. A vevő e-mail-címe **nem része** a bizonylatnak, a kézbesítési naplóban él (8.4 pont).
- A magánszemély vevő neve és címe a számlának kötelező adata, de a NAV-adatszolgáltatásban **nem szerepelhet** (F5; F3 2.1.4.1): a HU-profil XML-építője magánszemélynél kihagyja.

## 6. Magyar országprofil (`invoicing-hu`): adattartalom

### 6.1 A számla kötelező adattartalma (F1, 169. §)

| 169. § | Adat | Forrás a rendszerben |
|---|---|---|
| a) | a számla kibocsátásának kelte | a lezárás napja (`Europe/Budapest`) |
| b) | sorszám, amely a számlát kétséget kizáróan azonosítja | számlatömb (5.2) |
| c) | az eladó adószáma | eladó-pillanatkép |
| d) | a vevő adószáma a da)–dc) esetekben | vevő-pillanatkép; belföldi adóalanynál kötelező, a profil ellenőrzi |
| e) | az eladó és a vevő neve és címe | pillanatképek |
| f) | a termék vagy szolgáltatás megnevezése, mennyisége (és a törvény szerinti esetekben vtsz./TESZOR) | tételek; a mértékegység kötelező a profilban |
| g) | a teljesítés időpontja, ha eltér a kibocsátás keltétől | `fulfillment_date`; a profil mindig feltünteti |
| h) | „pénzforgalmi elszámolás” kifejezés, ha alkalmazandó | eladói beállítás (SZ2) |
| i) | az adó alapja, az adó nélküli egységár, az alkalmazott árengedmény | tételek |
| j) | az alkalmazott adó mértéke | tétel `vat_rate_bp` |
| k) | az áthárított adó | tétel és összesítő |
| l) | „önszámlázás” | nem támogatott (elutasítva) |
| m) | adómentesség esetén jogszabályi hivatkozás | kötelező szöveg a kulcs kódjából (pl. alanyi adómentesség); a szövegek megerősítendők (TD21) |
| n) | „fordított adózás” | az első kiadásban nem támogatott |
| o)–q) | új közlekedési eszköz, különbözeti adózás | nem támogatott |
| r) | pénzügyi képviselő adatai | nem támogatott |

A fizetési határidő és a fizetési mód a törvényi listában nem szerepel, de a számla-minta (Billingo/Számlázz.hu) része: a profil megjeleníti és a fizetési módot megköveteli. A pénznem megjelölése, a megjelenési forma (elektronikus/papír) és a kiállító program megnevezése szintén a mintát követi; a programból (API-ból) kiállított számla jelölése megjegyzésként kerül a bizonylatra (TD22).

### 6.2 Az első kiadás hatóköre (TD8, elfogadva 2026-12-13)

Támogatott: belföldi eladó; vevő belföldi adóalany vagy magánszemély; forint; 27%, 18%, 5% kulcs és alanyi adómentes eladó (`aam`); normál számla, módosító, sztornó; elektronikus és papír megjelenés.

Elutasítva (a profil `validate()` mezőszintű hibával): külföldi és közösségi vevő, export, fordított adózás, tárgyi mentesség és a 0% egyéb esetei (amíg az SZ4 katalógus nem ad egyértelmű leképezést), előleg- és végszámla, gyűjtőszámla, egyszerűsített számla, önszámlázás, különbözeti adózás, pénzforgalmi elszámolás (amíg az SZ2 mezője nincs), külföldi pénznem (OI16-ig), csoportos adóalany, pénzügyi képviselő.

Indok: minden ág külön NAV-séma-ágat és könyvelői megerősítést kér; a szűk hatókör mérhető és igazolható, a bővítés szeletenként jön.

### 6.3 Vevő adószámának ellenőrzése

A belföldi adóalany vevő adószámát a kiállítás előtt a Core `TaxpayerLookup` szerződésén át lehet ellenőrizni (a NAV `queryTaxpayer` művelete erre szolgál, F3 1.). A hibás adószám a NAV-nál elutasítást okozhat (mérendő: M6), ezért a profil formai ellenőrzést mindig végez, a lekérdezés eredményét figyelmeztetésként mutatja (nem blokkol, mert a lekérdezés kimaradása nem akadályozhatja a számlázást).

### 6.4 Számlakibocsátási határidő

A számla kibocsátásáról legkésőbb a teljesítésig, de legfeljebb az attól számított észszerű időn belül kell gondoskodni; ez azonnali, ha az ellenértéket a teljesítésig megtérítik, egyébként 8 nap (F1, 163. §). A rendszer a teljesítés napjához képest 8 napnál későbbi kiállításnál figyelmeztet, nem tilt (a megítélés a bérlőé).

### 6.5 Külföldi pénznem és forintos ÁFA (OI16, TD18)

- A külföldi pénznemben kiállított számlán az áthárított adót forintban is fel kell tüntetni (F1, 172. §).
- Az alkalmazandó árfolyam **alapesetben** egy belföldön pénzváltási engedéllyel rendelkező hitelintézet eladási árfolyama; az **MNB** (vagy az EKB) hivatalos árfolyama csak akkor alkalmazható, ha az adóalany erről **előzetes bejelentést tesz az adóhatóságnak**, és a választásától a választás évét követő naptári év végéig nem térhet el (F1, 80. § (2)–(4), 80/A. §).
- Az időpont: főszabály szerint a teljesítés; az 58. § szerinti ügyleteknél a számla kibocsátása; előlegnél és bizonyos esetekben a fizetendő adó megállapítása (F1, 80. § (1)).
- Következmény a tervre: a rendszer **nem állíthatja be magától az MNB-árfolyamot**. A bérlő beállítása: (a) MNB-árfolyam, a bejelentés megtörténtének nyilatkozatával és dátumával, (b) EKB-árfolyam ugyanígy, (c) kézzel megadott árfolyam a forrás megnevezésével (hitelintézeti eladási árfolyam). A bizonylat eltárolja az árfolyamot, a forrását és a napját. A megbízásban szereplő „MNB-árfolyammal” minta tehát az (a) esetet jelenti, a bérlő nyilatkozata mellett.
- A NAV-adatszolgáltatásban az árfolyam kötelező (forintos számlán 1), `decimal(14,6)`, nullánál nagyobb (F4 `ExchangeRateType`; F3).
- Megerősítendő: hétvégén és munkaszüneti napon melyik közzétett árfolyam „érvényes” a teljesítés napján; a forintos ÁFA kerekítése kulcsonként vagy soronként (a D27 elve szerint kulcsonként javasolt); a Számlázz.hu gyakorlata **mérendő** (a D28 „nem derült ki” pontja).
- **Megvalósítás (OI16, 2.9.0 / 2.7.0):**
  - Az árfolyamforrás szerződése a magban van (`Contracts\Country\ExchangeRateResolver`, `ManualExchangeRate`, `ExchangeRateUnavailable`, `TaxCurrencyConverter`); az MNB- és az EKB-árfolyamot az `invoicing-hu` modul tölti be a nyilvános forrásból (`ft:invoicing-hu:import-rates`, napi 17:30 `Europe/Budapest`, az `INVOICING_HU_RATE_IMPORT_ENABLED` kapcsoló mögött, alapból KI) a platformszintű `invoicinghu_exchange_rates` táblába. Az MNB-árfolyam forint / 1 egység (az egységgel normálva), az EKB forintárfolyama forint / EUR; egy `X` pénznem keresztárfolyama `forint/EUR ÷ X/EUR`, hat tizedesre kerekítve (HalfUp).
  - A teljesítés napjára a **legutóbbi, azt megelőző vagy azzal egyező közzétett** árfolyam érvényes, legfeljebb 10 napra visszamenőleg; a bizonylat a ténylegesen közzétett nap dátumát tárolja (`exchange_rate_date`), így a hétvégi teljesítés a pénteki árfolyamot és annak napját viszi. Nincs közzétett árfolyam → a kiállítás elutasítva (`rate_not_published`), csendes alapérték nincs.
  - A bérlő nyilatkozata (`invoicinghu_exchange_rate_settings`; `GET/PUT/DELETE /app/invoicing/hu/exchange-rate`, `invoicing.own.manage`, az `invoicing-hu.foreign-currency` flag mögött): `mnb` vagy `ecb` a bejelentés dátumával és a megerősítéssel, vagy `manual`. A hivatalos alap a nyilatkozat évét követő év végéig nem váltható és nem vonható vissza (80/A. §). Kézi árfolyam csak `manual` alap mellett adható meg, a forrás megnevezésével (`manual:<név>`); a hivatalos árfolyam nem erőltethető.
  - A forintos összegek **egyetlen szabállyal, árfolyamkulcsonként** (`TaxCurrencyConverter::allocate`): a kulcs külföldi pénznemű nettója és ÁFÁja külön-külön egész forintra átváltva (HalfUp) adja a kulcs összesítőjét; a sorok forintos nettója és ÁFÁja ennek a legnagyobb maradék módszerű elosztása (a sor pontos értékének padlója, a hiányzó forintok a legnagyobb törtrészű soroknál, egyenlőségnél az előbbi soron), így a sorok összege kulcsonként és a számla összege is pontosan az összesítő; a bruttó mindenhol nettó + ÁFA. Egy sor értéke legfeljebb egy forinttal tér el a pontostól. Az XML-ben a sor-, a kulcs- és a számlaszintű `…HUF` mezők ugyanebből az elosztásból jönnek (`NavAmounts`); nem forintos számla árfolyam nélkül vagy érvénytelen (nem pozitív, rossz alakú) árfolyammal nem építhető (`exchange_rate: required` / `invalid`), soha nincs 1-es alapérték. Az összesített forintos ÁFA a bizonylaton (`tax_total_tax_currency`), a PDF-en és az XML-ben egyezik; a sztornó a tükrözött (negált) értéket viszi, a módosító és a sztornó az eredeti pénznemét és árfolyamát másolja.
  - Hatókör: csak az `EUR` és az `USD` (`invoicing-hu.foreign_currencies`), magyar eladó és magyar vevő; külföldi vevő, közösségi és export ügylet továbbra sincs. A saját pénznemük szerint külföldi, flag nélküli bérlők árfolyam nélkül a régi módon működnek tovább.
  - **Könyvelői megerősítés kell az éles előtt** (TD18): az árfolyam napja, a hétvégi és munkaszüneti napi árfolyam (a megvalósítás az előző közzétett napot veszi), a kulcsonkénti forintos kerekítés, és hogy a külföldi pénznemben egész centre kerekített ÁFA átváltása a megfelelő alap, vagy a forintos nettóból számolt ÁFA (lásd az M14 mérés figyelmeztetését).

## 7. NAV Online Számla 3.0: a teljes folyamat

### 7.1 Jogi keret (hivatalos forrásból)

- **Kör:** 2021. január 4-től minden olyan számláról és számlával egy tekintet alá eső okiratról adatot kell szolgáltatni, amelyre az Áfa tv. számlázási szabályai vonatkoznak, a vevő jogállásától függetlenül: a nem adóalany személynek és a külföldi adóalanynak kiállított számláról is (F5, F7; F3 bevezető: Áfa tv. 10. melléklet 1. pont). Kivétel többek közt a távolról nyújtott szolgáltatások egyablakos rendszerben elszámolt köre (F3 bevezető, F7).
- **Határidő számlázó programnál:** a számla adatait a kiállításakor **azonnal**, XML-formátumban kell továbbítani (F2, 13/A. § (1)); a NAV tájékoztatója szerint „azonnal, emberi beavatkozás nélkül” (F5). A nyomtatványon (számlatömbben) kiállított számla négy, illetve 500 000 Ft áthárított adótól egy naptári napos határideje (F5) **a számlázó programra nem vonatkozik**.
- **Mikor teljesített:** az adatszolgáltatás akkor teljesített, ha a sikeres feldolgozást a NAV rendszere **visszaigazolta** (F2, 13/A. § (3); F3 1.1: csak a `DONE` állapot számít befejezettnek).
- **Hibás beküldés:** ha a visszaigazolás szerint az adat nem dolgozható fel, a hiba elhárítása után meg kell ismételni (F2, 13/A. § (4)); sikeres visszaigazolás utáni hiba esetén is ismételni kell, és ezt a NAV rendszerében jóvá kell hagyni (13/A. § (5)); a hibás vagy sikertelen adatszolgáltatás kézi rögzítéssel is pótolható (13/A. § (6)); ha a hiba az észleléstől **3 munkanapon belül** nem hárul el, az adatszolgáltatást a hiba elhárításáig kézzel kell teljesíteni (13/A. § (7)).
- **Üzemzavar:** ha a NAV fogadó rendszere nem érhető el, a megszűnését követő **24 órán belül** kell beküldeni (F2, 13/B. § (3)); ha az adózó saját rendszere az ok, az üzemzavar elhárulását követő 24 órán belül (13/B. § (4)); ha a saját üzemzavar **48 óránál tovább** tart, azt a 48 óra letelte előtt **be kell jelenteni a NAV-nak**, és az adatokat kézzel kell rögzíteni (13/B. § (5)).
- **Számlázó program követelményei:** folyamatos sorszámozás (8. § (1) a)); „adóhatósági ellenőrzési adatszolgáltatás” funkció (8. § (1) c), 11/A. §: időszakra vagy sorszámtartományra szűrhető export); elektronikus adattovábbítás (8. § (1) d)); a fejlesztő nyilvántartja a program nevét és azonosítóját, csak adóalanynak értékesíthet, és **felhasználói dokumentációt** ad át, amely a program minden funkcióját felsorolja („a számlázó program kizárólag a dokumentációban szereplő funkciókat hajthatja végre”); a dokumentációt a felhasználó az elévülésig megőrzi (F2, 9–10. §).
- **A számlázó program bejelentése:** a 23/2014. NGM rendelet 11. §-a a hatályos szövegben üres (a lábjegyzet szerint hatályon kívül helyezte a 17/2020. (XII. 30.) PM rendelet); a NAV 2014-es GYIK-ja még bejelentési kötelezettséget ír le (F8). A megszűnés időpontja és az, hogy a bérlőnek maradt-e bármilyen bejelentési teendője, **megerősítendő** (TD14).
- **Szankció:** a késedelmes, hiányos, hibás vagy valótlan adatszolgáltatás mulasztási bírsággal sújtható (F5); az összeg **megerősítendő**.
- **Nem sikerült hivatalos forrásból beolvasni:** az Áfa tv. 10. számú mellékletének teljes szövegét (a jogszabálytár oldala a mellékletek előtt levágódott); a fenti állítások a 23/2014. NGM rendeletből, a NAV tájékoztatóiból és a NAV interfész-specifikációjának a mellékletet idéző bevezetőjéből származnak. A melléklet 4–5/C. pontja (a kötelező adatkör) az OI8 szelet előtt elolvasandó (M0).

### 7.2 Regisztráció, technikai felhasználó, kulcsok

- Az adatszolgáltatásra kötelezett adózónak érvényes regisztrációja kell az Online Számla rendszerben, és **technikai felhasználót** kell létrehoznia; technikai felhasználót csak elsődleges felhasználó hozhat létre; a technikai felhasználóhoz **aláírókulcs** és **cserekulcs** tartozik, amelyeket az elsődleges felhasználó generál a webes felületen (F3 „Conditions of use”; F6). A jogosultságkezelés 2024 áprilisa óta a NAV Felhasználókezelőben történik (F6).
- A regisztráció **környezetenként külön** érvényes: a tesztkörnyezetben létrehozott regisztráció, technikai felhasználó és kulcs élesben nem használható, és fordítva (F3).
- A gép-gép kapcsolat használatához szükséges adatok nyilvántartásba vétele előfeltétel (F2, 13/A. § (2)); új adatszolgáltatónak legkésőbb az első érintett számla kiállításának napjáig regisztrálnia kell (F7).
- **A regisztrációt és a kulcsgenerálást a bérlő végzi a NAV felületén**; a rendszer ezt nem tudja helyette elvégezni. Az aktiválási varázsló lépésről lépésre vezet, és a beírt adatokat `tokenExchange` hívással ellenőrzi.

Tárolás és rotáció (az Invoicing mag meglévő tárolójára építve, SZ5):

- Bérlőnként és környezetenként egy készlet: `login`, `password` (vagy a SHA-512 lenyomata), `tax_number` (az adószám első 8 jegye), `signing_key`, `exchange_key`. Titkosítva (`encrypted:array`, az `APP_KEY`-jel; rotáció: [`docs/app-key-rotation.md`](../../../app-key-rotation.md)), a modell a mezőt elrejti, az érték csak a `secret()` metódussal olvasható, a napló-redakció listáján szerepel.
- **Rotáció:** az új készlet „függő” állapotban mentődik, a rendszer `tokenExchange` próbával igazolja, és csak siker után váltja le az aktívat (a régi azonnal törlődik). Sikertelen próba esetén az aktív készlet marad. Minden változás `invoicing.nav_credentials.changed` audit (mezőnevek, érték nélkül; ma is létezik).
- A felület a titkot soha nem mutatja vissza (csak „beállítva” jelzés és az utolsó igazolás ideje); titok nem kerül naplóba, kivételüzenetbe, `failed_jobs` rekordba, Inertia-propba vagy API-válaszba.
- A kulcsok kezelése a Tulajdonos szerepkörhöz és megerősített jelszóhoz kötött; kétfaktoros belépés megkövetelése: TD11.
- Kompromittálódás gyanúja: a bérlő a NAV felületén új kulcsot generál (a régi ott érvénytelenné válik), majd a rendszerben rotál; a runbook ezt írja le.

### 7.3 Szoftverazonosító és regisztrációs követelmények

- A `softwareId` pontosan 18 karakter, mintája `[0-9A-Z\-]{18}` (F4 `SoftwareIdType`; F3 1.3.3). A `software` blokk kötelező mezői: `softwareId`, `softwareName` (≤ 50), `softwareOperation` (`LOCAL_SOFTWARE` | `ONLINE_SERVICE`), `softwareMainVersion` (≤ 15), `softwareDevName` (≤ 512), `softwareDevContact` (≤ 200, a fejlesztő **élő** e-mail-címe); nem kötelező: `softwareDevCountryCode`, `softwareDevTaxNumber` (F3 1.3.3).
- Ajánlás az azonosító képzésére: az első két karakter a fejlesztő országkódja, utána a fejlesztő adószáma, a többi karaktert a fejlesztő képzi egyedire; ugyanaz a szoftververzió-példány ugyanazt az azonosítót küldje; a NAV az azonosítót és az e-mail-címet a fejlesztő értesítésére használja üzemeltetési probléma esetén (F3 1.3.3).
- **A szoftver vagy a fejlesztő előzetes NAV-regisztrációját vagy jóváhagyását a specifikáció nem írja elő**: az interfész bármely, a sémának megfelelő XML-t küldő számlázó program számára elérhető (F3 „Technical requirements”). Ez az olvasott (dátum nélküli) angol példányon alapul; a 2026.02.12-i magyar példányon újra ellenőrizendő (M0).
- A mai konfiguráció (`FOUNTAINTRADE-2000`, `FountainTrade`, `support@fountaintrade.hu`) formailag megfelel a mintának, de a belső nevet viszi külső rendszerbe, és a kapcsolattartó cím nem a rögzített cím. A Tulajdonos döntése (TD12, 2026-12-13): a program neve `Vendolum`, a kapcsolattartó cím `contact@vendolum.com` (a postafiók létezése és olvasása megerősítendő), a `softwareId` 18 karakteres a fenti minta szerint; a konkrét `softwareId` értéket és a fejlesztő adatait a Tulajdonos adja meg. Az OI0b az értékeket konfigurációba vette (SZ6: `config/invoicing.php` `nav.software`, környezeti változók `NAV_SOFTWARE_*`): név `Vendolum`, kapcsolattartó `contact@vendolum.com`, fejlesztő `Fountainbridge`, országkód `HU`; a `softwareId` alapértéke a mai `FOUNTAINTRADE-2000` **helyőrző marad** a Tulajdonos konkrét értékéig (a formáját az `ft:preflight` ellenőrzi), az adószám üres. Az OI7 a konkrét érték és a megerősített postafiók nélkül nem indul.

### 7.4 Végpontok, hitelesítés, technikai szabályok (F3, F4, F10)

- Környezetek: teszt `https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3`, éles `https://api.onlineszamla.nav.gov.hu/invoiceService/v3` (a webes felület: `onlineszamla-test.nav.gov.hu`, `onlineszamla.nav.gov.hu`).
- Műveletek: `/tokenExchange`, `/manageInvoice`, `/manageAnnulment`, `/queryTransactionStatus`, `/queryTransactionList`, `/queryInvoiceCheck`, `/queryInvoiceData`, `/queryInvoiceDigest`, `/queryInvoiceChainDigest`, `/queryTaxpayer`. Mind `POST`, `content-type` és `accept`: `application/xml`, UTF-8.
- Fejléc: `requestId` (minta `[+a-zA-Z0-9_]{1,30}`, adózónként egyedi a sikeresen feldolgozott kérésekre), `timestamp` (UTC, `…Z`, ezredmásodpercig; a szerveridőtől legfeljebb ±1 nap), `requestVersion` `3.0`, `headerVersion` `1.0`.
- Felhasználó: `login`, `passwordHash` (a jelszó SHA-512 lenyomata nagybetűvel, `cryptoType="SHA-512"`), `taxNumber` (8 jegy), `requestSignature` (`cryptoType="SHA3-512"`).
- **Aláírás:** `manageInvoice` és `manageAnnulment` esetén a részleges hitelesítő érték (`requestId` + a `timestamp` `YYYYMMDDhhmmss` maszkkal, UTC + az aláírókulcs), amelyhez indexsorrendben hozzáfűződik minden tétel SHA3-512 lenyomata nagybetűvel (a művelet szövege + a base64 tartalom); az egész SHA3-512 lenyomata nagybetűvel. Más műveleteknél csak a részleges érték lenyomata (F3 1.5).
- **Token:** egyszer használatos, a `tokenExchange` adja a cserekulccsal titkosítva (AES-128 ECB), jelenleg a kiadástól számított **5 percig** érvényes (az érték változhat; a válasz tartalmazza az érvényességet); adatszolgáltatásonként külön token kell (F3 1.1).
- **Köteg:** egy `manageInvoice` kérésben legfeljebb 100 számla (index 1–100, folytonos); a NAV a kliensben paraméterezni javasolja (F3 1.1; F4).
- **Méret:** a kérés törzse legfeljebb 10 MB; nagyobb számla GZIP-pel tömöríthető (`compressedContent`), a legkisebb tömörítési fokozattal (F3 1.6.5).
- **Idő:** a szerver jellemző válaszideje 200 ms alatt, a szinkron időkorlát 5 s, az abszolút 60 s; a 60 másodperces időtúllépés nem jelenti a beküldés sikertelenségét (F3 1.6.6).
- **Forgalomkorlát:** korlátozott végponton IP-címenként másodpercenként 1 kérés, a többlet késleltetve, 60 s várakozás után megszakítva (F3 1.6.11). A specifikáció listája „v1 endpoints” alatt sorolja a végpontokat; hogy a v3-ra pontosan mely végpontokra érvényes, **mérendő** (M10). A terv úgy számol, hogy **a platform minden bérlője egyetlen kimenő IP-címről hív**, ezért a korlát platformszintű.
- **Karbantartás:** kétféle mód (csak a tokenkérést tiltó, illetve mindent tiltó); a hiba `MAINTENANCE_MODE` (F3 1.6.8, 3.2).
- **Verziók:** a specifikációs mappában 2025-ös és 2026-os (legutóbb 2026.02.12) kiadások vannak (F10), és a NAV közös sémájának új (NTCA 2.0, kiadásra jelölt) változata jelent meg 2026-ban (F11). Hogy ez érinti-e a 3.0 interfészt, **mérendő és követendő** (15. pont, K4).

### 7.5 Az adatszolgáltatás folyamata és állapotgépe

```
pending ──► submitting ──► awaiting_result ──► accepted
   ▲            │                │         └─► accepted_with_warnings
   │            │                └─► rejected  (adat hibás: javítás, majd újraküldés)
   │            └─► unknown ──► (5 perc) ──► recover ──► awaiting_result | pending
   └── retry_later ◄── (átmeneti vagy NAV-oldali hiba)
halted  (hitelesítési vagy regisztrációs hiba: emberi lépés kell)
```

1. **Kiállításkor** a saját számlázó ugyanabban a kérésben, a PDF tárolása után felveszi az `invoicing_own_tax_reports` sort (`pending`, `due_at` = a kiállítás időpontja), és a commit után sorfeladatot indít a `invoicing` soron (bérlő-kontextussal, bérlőnkénti méltányossággal). Emberi lépés nincs.
2. **Beküldés** (`submit`): a HU-modul XML-t épít a bizonylat `payload`-jából (6. pont), a sémával ellenőrzi, tokent kér, majd `manageInvoice`-t hív (`CREATE`, `MODIFY` vagy `STORNO`). A kérés előtt eltárolja a `requestId`-t és a belső XML lenyomatát (`invoicing_hu_nav_transactions`, `prepared`); siker esetén a `transactionId`-t (`sent`).
3. **Eredmény** (`check`): `queryTransactionStatus` a `transactionId`-val, növekvő időközzel (javaslat: 5 s, 15 s, 60 s, 5 perc, majd 15 percenként). Csak a `DONE` számít befejezettnek; `DONE` üzenet nélkül vagy csak `INFO`-val → `accepted`; `DONE` `WARN` üzenettel → `accepted_with_warnings` (a bérlő látja a figyelmeztetést; a teendő megítélése az övé, lásd 13/A. § (5)); `ABORTED` → `rejected` a hibakódokkal. `RECEIVED`, `PROCESSING`, `SAVED` → várakozás (F3 1.8.8).
4. **Elveszett válasz** (`unknown`): ha a `manageInvoice` időtúllépéssel zárul és nincs `transactionId`, **nem küld azonnal újra**: 5 percet vár, majd `queryTransactionList`-tel listázza az elmúlt kb. 10 perc tranzakcióit; az ismeretlen azonosítóra `queryTransactionStatus`-t hív `returnOriginalRequest=true` értékkel, és a visszakapott tartalom alapján párosít. Ha nincs ilyen tranzakció, azonnal újraküld (F3 1.9.2). A párosítás kulcsa a belső XML lenyomata.
5. **Sorrend:** módosító vagy sztornó beküldése előtt meg kell várni az eredeti számla `DONE` állapotát (F3 2.5); ezt a `depends_on_report_id` biztosítja. A módosítás `requestVersion`-ja nem lehet alacsonyabb az eredetiénél (F3 1.6.9).
6. **Kötegelés:** az első kiadás számlánként egy kérést küld (egyszerűbb hibakezelés); a kötegelés (≤ 100, egy token érvényességén belül, emberi beavatkozás nélkül: F3 1.9.1) a teljesítmény-szelet része (OI20), ha a mérés indokolja.

### 7.6 Elektronikus számla és lenyomat

- A NAV-séma megjelenési formái: `PAPER`, `ELECTRONIC`, `EDI`, `UNKNOWN` (F4). A bizonylat `appearance` mezője a kiállításkor dől el, és utólag nem változik.
- Az adatszolgáltatás `electronicInvoiceHash` eleme az elektronikus számla (pl. aláírás nélküli PDF) lenyomatát viheti; ez nem kötelező, de a NAV leírása szerint az elektronikus számla hitelességének és sértetlenségének igazolását és az archiválást támogatja (F3 2.6.1; az 1/2018. ITM rendeletre hivatkozva). **Javaslat:** elektronikus megjelenésnél a PDF SHA3-512 lenyomata bekerül (`completenessIndicator=false`); ezért a PDF-et a beküldés **előtt** kell elkészíteni, és soha nem renderelhető újra. Megerősítendő, hogy ez a megoldás a bérlő megőrzési kötelezettsége szempontjából mit jelent (TD16).
- A `completenessIndicator=true` (amikor maga a beküldött XML az elektronikus számla) **nem cél**: magánszemély vevőnél nem használható, és az ilyen adatszolgáltatás technikailag nem érvényteleníthető (F3 2.6.2, 2.4).
- Elektronikus számlához a vevő beleegyezése kell (F1, 175. § (3)); a beleegyezés történhet írásban, szóban vagy ráutaló magatartással, a NAV rendszerén kívül (F3 2.6.2 f)). A rendszer a kiállításkor a bérlőtől nyilatkozatot kér (alapbeállításként menthető); a beleegyezés megszerzése a bérlő dolga. A papír megjelenésű számla e-mailes PDF-jének minősítése **megerősítendő** (TD15).
- A számla eredetének hitelességét, adattartalmának sértetlenségét és olvashatóságát a megőrzési idő végéig biztosítani kell (F1, 168/A. § (1)).

### 7.7 Hibák és újraküldés

| Jel | Besorolás | Teendő |
|---|---|---|
| hálózati hiba, időtúllépés a `tokenExchange`-nél | átmeneti | `retry_later`, növekvő várakozással |
| időtúllépés a `manageInvoice`-nál, nincs `transactionId` | bizonytalan | `unknown`, helyreállítás a 7.5/4 szerint |
| HTTP 5xx, 503, `MAINTENANCE_MODE` | NAV-oldali | `retry_later`; a kimaradás kezdete és vége naplózva (a 24 órás határidő a megszűnéstől számít) |
| `INVALID_SECURITY_USER`, `NOT_REGISTERED_CUSTOMER`, `INVALID_CUSTOMER`, `INVALID_USER_RELATION`, `FORBIDDEN`, `INVALID_REQUEST_SIGNATURE`, `INVALID_EXCHANGE_TOKEN` ismétlődően | a bérlő beállítása | `halted`: a bérlő beküldései megállnak, értesítés a Tulajdonosnak (7.8) |
| `INVALID_REQUEST`, séma- vagy verzióhiba (`INVALID_REQUEST_VERSION`, `REQUEST_VERSION_NOT_ALLOWED`), `INVALID_TIMESTAMP`, `REQUEST_ID_NOT_UNIQUE`, `INDEX_NOT_SEQUENTIAL` | a mi hibánk | platformszintű riasztás; a sor `retry_later` marad a javításig; ugyanazzal a tartalommal vakon nem ismétel |
| `ABORTED` üzleti `ERROR`-ral | adat hibás | `rejected`: a hibakód és a mutató megjelenik; ha a számla adata hibás, módosító vagy sztornó kell; ha az XML-építő hibás, javítás után újraküldés |
| `DONE` `WARN`-nal | elfogadva | megjelenítés; a bérlő dönt |

A hibakódok zárt listája szándékosan nincs a sémában (a NAV bővítheti: F3 3.); ismeretlen kód `retry_later` + riasztás, nem `halted`. A felhasználónak mutatott szöveg a kód alapján fordított, a NAV nyers üzenete csak a részletező nézetben látszik (személyes adat nélkül).

Újrapróbálás: növekvő várakozás (javaslat: 1, 5, 15 perc, 1 óra, majd óránként), felső korlát nélkül, amíg a sor nyitott; a sorfeladat újrafuttatása soha nem jelent második `manageInvoice`-t ugyanarra a bizonylatra, amíg az előző kísérlet kimenete nem ismert.

**Technikai érvénytelenítés** (`manageAnnulment`): csak `DONE` állapotú, hibás adattartalmú beküldésre, és a NAV webes felületén jogosult felhasználó **jóváhagyása** kell hozzá; megvalósítása nem kötelező, a kézi út mindig megmarad (F3 2.4). Az első kiadás nem valósítja meg: a runbook a kézi utat írja le (TD17).

### 7.8 Felfüggesztés, határidők, riasztás

- **Határidő-figyelő** (a `ReceiptData` `ReceiptDeadlineMonitor` mintájára): ütemezett parancs, amely a nyitott sorokat a `due_at`-hoz méri.

| Nyitott sor kora | Következmény |
|---|---|
| 15 perc | figyelmeztetés a bérlő számlázási oldalán |
| 4 óra | értesítés a Tulajdonosnak és a Vezetőnek; platform-riasztás |
| 24 óra (saját oldali ok) | új számla kiállítása letiltva a bérlőnél, amíg a beküldés nem rendeződik (javaslat, TD13); sztornó és módosító továbbra is kiállítható |
| 40 óra (saját oldali ok) | sürgős értesítés: a 48. óra előtt a bérlőnek be kell jelentenie az üzemzavart a NAV-nak, és kézzel kell rögzítenie (F2, 13/B. § (5)); a runbook lépései |
| 3 munkanap (`rejected`, javítatlan) | értesítés: az adatszolgáltatást kézzel kell teljesíteni a hiba elhárításáig (F2, 13/A. § (7)) |

- **NAV-oldali kimaradás** alatt a kiállítás **nem áll le**: a számlák kiállíthatók, a beküldés a megszűnés után 24 órán belül megtörténik (F2, 13/B. § (3)); a kimaradást a platform egyetlen, közös megszakítója (circuit breaker) érzékeli, hogy ne minden bérlő külön próbálkozzon.
- **`halted`** állapotból a bérlő a kulcsok javításával és sikeres `tokenExchange` próbával lép ki; a függő sorok ezután maguktól kimennek.
- A küszöbök konfigurálhatók (OI18: `invoicing-own.deadlines` az InvoicingOwn modulban, mert a figyelő országfüggetlen), érvénytelen érték esetén fail-closed (a `ft:preflight` FAIL-t ad). Megvalósítás és a pontos szabályok: [`docs/modules/InvoicingOwn/details.md`](../../InvoicingOwn/details.md) „Határidő-figyelő és kiállítás-tiltás (OI18)”.
- Hogy a saját oldali hiba hány óra után tiltsa az új kiállítást, jogi megítélést is kér (a számlakibocsátási kötelezettség attól még fennáll): TD13.

### 7.9 Az XML tartalma (OI8, OI13)

- A beküldött belső XML az `invoiceData.xsd` szerinti `InvoiceData`; a tesztek a hivatalos XSD-vel ellenőriznek (a séma a tárba kerül, rögzített változatban, a forrás megjelölésével).
- Fő elemek: `invoiceNumber`, `invoiceIssueDate`, `completenessIndicator`, `invoiceMain/invoice/invoiceHead` (`supplierInfo`, `customerInfo` a `customerVatStatus`-szal: `DOMESTIC`, `OTHER`, `PRIVATE_PERSON`; `invoiceDetail`: `invoiceCategory` `NORMAL`, `invoiceDeliveryDate`, `currencyCode`, `exchangeRate`, `paymentMethod`: `TRANSFER`, `CASH`, `CARD`, `VOUCHER`, `OTHER`, `paymentDate`, `invoiceAppearance`), `invoiceLines`, `invoiceSummary` (kulcsonkénti összesítő forintban is) (F4).
- A `vatRate` választási ágai (`vatPercentage`, `vatExemption`, `vatOutOfScope`, `vatDomesticReverseCharge`, …) közül az első kiadás a `vatPercentage` (27/18/5%) és az alanyi adómentesség ágát használja; a pontos elem és esetkód az SZ4 katalógusból jön, és **mérendő** (M5).
- Magánszemély vevőnél a név és a cím nem kerül az XML-be (5.6).
- Módosító és sztornó: `invoiceReference` (`originalInvoiceNumber`, `modificationIndex`, `modifyWithoutMaster=false`), a sorok `lineModificationReference`-szel (**a mérés szerint: minden sor `lineOperation=CREATE`, a `lineNumber` az okirat saját 1-től induló sorszáma, a lánc folytatólagos száma a `lineNumberReference`-ben**; M7), sztornónál ellentétes előjelű mennyiségek és összegek (F3 2.5.1–2.5.5).
- A kerekítés: a D27 kulcsonkénti ÁFÁja és a soronként elosztott érték viszonya a NAV ellenőrzéseihez (figyelmeztetés számítási eltérésre) **mérendő** (M4); a D27 2026-12-11-i Billingo-mérése (3 × 5 Ft, 27%: 15 / 4 / 19) a tesztkészlet része.
- A beküldött belső XML (személyes adatot tartalmaz, hitelesítő adatot nem) privát S3-on, a bérlő előtagján tárolódik, a bizonylattal azonos megőrzéssel; a külső boríték (jelszó-lenyomat, aláírás, token) **nem tárolódik**.

### 7.10 Ellenőrzési adatexport és dokumentáció (OI12)

- „Adóhatósági ellenőrzési adatszolgáltatás” funkció: a kiállított bizonylatok exportja kezdő és záró dátum, illetve kezdő és záró sorszám megadásával (F2, 11/A. §). A formátum a rendelet 2–3. melléklete, vagy a NAV leírása szerint az online adatszolgáltatás sémája is megfelel (F3 2.1.2); a magánszemély vevő neve és címe az exportban szerepel (F3; megerősítendő). A választott formátum: TD19.
- Felhasználói dokumentáció a saját számlázó minden funkciójáról (magyarul), verziózva, a bérlő számára letölthetően; a súgó (`/app/invoicing/help`) ennek a nézete. A dokumentációban nem szereplő funkciót a számlázó nem hajthat végre (F2, 10. § (2)): a funkciólistát teszt veti össze az útvonalakkal.
- A számlázó a bérlő felé „értékesített számlázó program”: a fejlesztőnek nyilvántartania kell a program nevét, azonosítóját, a vevőt és az értékesítés dátumát, és csak adóalanynak értékesíthet (F2, 9. §). Az aktiválás rögzíti a bérlő adószámát, a program nevét, azonosítóját és verzióját, és az időpontot (audit); a kötelezettség pontos tartalma **megerősítendő** (TD14).

## 8. PDF-motor, sablonok, letöltés, e-mail

### 8.1 PDF-motor

A tárban nincs PDF-könyvtár, és új függőség jóváhagyást kér (TD5). Követelmények: magyar ékezetek beágyazott betűkészlettel; többoldalas tételtábla ismétlődő fejléccel és „oldal/összes oldal” lábléccel; külső erőforrás betöltése tiltva (nincs távoli kép, betűkészlet vagy stíluslap, nincs JavaScript: SSRF és adatszivárgás ellen); 200 tételes számla 5 másodpercen belül, korlátos memóriával; PHP 8.5; a licenc illeszkedjen a zárt forrású, szolgáltatásként nyújtott használathoz.

| Lehetőség | Előny | Hátrány |
|---|---|---|
| A) tiszta PHP-könyvtár, HTML-ből (pl. dompdf vagy mPDF) | nincs új szolgáltatás; Blade-sablon; a tesztek a CI-ban futnak | korlátozott CSS; a teljesítmény és a PHP 8.5-támogatás mérendő; a licenc ellenőrizendő |
| B) külön renderelő szolgáltatás (fej nélküli böngésző) | teljes CSS, pontos megjelenés | új konténer élesben és a CI-ban, nagyobb támadási felület, üzemeltetési teher |
| C) programozott rajzolás (koordinátás könyvtár) | gyors, determinisztikus | a sablon kód, nem jelölőnyelv; országonként drága |

**Javaslat: A**, a `PdfRenderer` interfész mögött (az `invoicing-own` belső felülete), hogy a motor cserélhető legyen. A könyvtár kiválasztása az OI3 mérés eredménye (két jelölt ugyanazzal a 3 mintaszámlával: 1 tétel, 200 tétel, három adókulcs ékezetes szöveggel); a licencet és a PHP 8.5-kompatibilitást a mérés rögzíti, a döntés az Architekté és a Tulajdonosé.

Szabályok: a PDF a bizonylat `payload`-jából készül, nem a piszkozatból; **egyszer** renderelődik (a megszakadt első kísérlet folytatása nem újrarenderelés, 5.3 pont), a tárolt bájtok az eredeti; a metaadat (létrehozás ideje, azonosító) a kiállítás időpontjából származik; a sablonba kerülő minden szöveg kimenet-kódolt (a tételnév és a megjegyzés felhasználói bemenet); a logó csak ellenőrzött, a rendszer által újrakódolt raszterkép lehet.

### 8.2 Sablonok országonként

- A közös váz (fejléc, felek, tételtábla, összesítő, lábléc) az `invoicing-own`-ban van; az országprofil adja a blokkok sorrendjét, a címkék fordítási kulcsait, a kötelező szövegeket és az országfüggő blokkokat. A bizonylat nyelve a profil `languages()` listájából választható (HU: magyar, vagy kétnyelvű magyar–angol; US: angol).
- **Magyar sablon** (a 6.1 táblázat adatai), a számla-minta szerint: eladó és vevő neve, címe, adószáma; sorszám; kelte, teljesítés, fizetési határidő; fizetési mód; tételek (megnevezés, mennyiség, mértékegység, nettó egységár, nettó, kulcs, ÁFA, bruttó); **ÁFA-kulcsonkénti összesítő**; végösszeg; pénznem; külföldi pénznemnél az ÁFA forintban, az árfolyam, a forrása és a napja; a kötelező kifejezések; megjelenési forma („elektronikus számla” jelölés); módosítónál és sztornónál hivatkozás az eredeti számlára; a kiállító program megnevezése és a programból kiállítás jelölése; oldalszám.
- **USA-sablon** (`invoicing-us`, `DocumentOnly`): „Invoice” cím; eladó neve és címe (adóazonosító nem kötelező); vevő neve és címe; számlaszám; kelte; fizetési feltétel és határidő; tételek; részösszeg; adó soronként megadott mértékkel és megnevezéssel (pl. „Sales tax”); végösszeg; fizetési tudnivalók; megjegyzés. **Nincs** ÁFA-szóhasználat, és nincs adóhatósági beküldésre utaló szöveg. A mezőlista üzleti konvenció: szövetségi szintű kötelező számlaformátumot ez a terv hivatalos forrásból **nem ellenőrzött**, az állami szintű előírások adótanácsadói megerősítést kérnek (TD23).
- Az USA-profil adókezelése: a rendszer nem számol adót joghatóság szerint; a tétel adómértékét a bérlő adja meg (0 is lehet), az összesítés mértékenként történik (a D27 számítása), a megnevezés szabad szöveg. A profil nem használ ÁFA-kódot (a Core US-törzse csak `exempt` értéket ismer). A megvalósításban a `vatCodes()` az `['exempt']` (a szerződéses teszt nem üres listát kér), a sor adónevét és mértékét a `TenantSuppliedTaxRates` jelölő miatt a profil `validate()`-je ellenőrzi, nem a Core-törzs (OI17).
- **Brit sablon** (`invoicing-uk`, `DocumentOnly`): „Invoice” cím (sztornó: „Credit note”); eladó neve, címe és áfa-azonosítója (VAT registration number); vevő neve és címe; számlaszám; kelte és a teljesítés napja (adópont); tételek; soronkénti áfa-név és -mérték a bérlőtől, mértékenkénti összesítő (VAT summary); végösszeg. Nincs magyar adóhatósági kifejezés és nincs beküldés (Making Tax Digital nem része). A mezőlista üzleti konvenció, brit adótanácsadó vagy jogász megerősítése kell az éles előtt (TD46).
- **Közlés** (`disclosure`): a beállításnál, az aktiválásnál és a súgóban minden profilnál látszik, mit végez el a rendszer és mit nem. HU: „a kiállított számlák adatait a rendszer beküldi a NAV-nak”. US: „a rendszer bizonylatot készít; adóhatósági bejelentés nem történik; az adókötelezettségek megállapítása és teljesítése a felhasználó feladata”. A szövegek jogi átnézést kérnek (D5).
- Profil nélküli országban a saját számlázó **nem választható** (a szolgáltató-választóban nem jelenik meg; a szerver 422-t ad). A [`fountaintrade-plan.md`](../../../fountaintrade-plan.md) 13. pontjának „Kereskedelmi” szintje ennek megfelelően át van írva (saját számla csak országmodullal): TD2, elfogadva 2026-12-13.

### 8.3 Letöltés

- Útvonal: a mag meglévő, bérlőre szűrt PDF-végpontja (`application/pdf`, `attachment`, `nosniff`, `Cache-Control: private, no-store`); jogosultság: `invoicing.invoices.view`. A fájlnév a sorszámból képzett, biztonságos alak.
- Minden letöltés audit (`invoicing.invoice.pdf_downloaded`: ki, mikor, melyik számla); a Könyvelő szerepkör letölthet.
- Tömeges letöltés (időszak vagy sorszámtartomány, ZIP + jegyzék a lenyomatokkal) sorfeladatként, a `TenantInvoiceExport` mintájára, önkiszolgálóan (OI12): a saját számlázónál a nálunk tárolt PDF **az eredeti** elektronikus számla, ezért a bérlőnek bármikor ki kell tudnia menteni (9.5 pont).
- A privát API PDF-végpontja változatlan (az archivált PDF-et adja, a saját PDF is oda kerül).

### 8.4 E-mail-kézbesítés (Invoicing mag, szolgáltatófüggetlen)

Új táblák a magban: `invoicingmail_deliveries` (`tenant_id`, `invoice_id`, `channel` = `email`, `recipient` (titkosítva), `recipient_hash`, `mode` = `attachment` | `link`, `status`, `provider_message_id`, `subject`, `locale`, `actor_id`, `attempt_of_delivery_id`, `queued_at`, `sent_at`, `delivered_at`, `failed_at`, `failure_code`) és `invoicingmail_events` (`delivery_id`, `type`, `occurred_at`, `provider_event_id` egyedi).

- **Ki küldhet:** `invoicing.invoices.send` (javaslat: Tulajdonos, Vezető). Csak **kiállított** számla küldhető, amelynek van tárolt PDF-je; piszkozat és `uncertain` nem.
- **Címzett:** alapból a vevő e-mail-címe (SZ2; a Customers modulból előtöltve, a számlán szerkeszthető), legfeljebb 3 cím egy küldésben; a cím formai ellenőrzése a szerveren.
- **Feladó:** a platform igazolt domainje (`MAIL_FROM_ADDRESS`); a megjelenő név a bérlő cégneve, a `Reply-To` a bérlő megadott kapcsolattartó címe. A bérlő saját domainjéről küldés nem része a tervnek.
- **Tartalom:** rögzített, fordított sablon (számlaszám, kiállító, összeg, határidő) és a bérlő rövid, **csak szöveges** üzenete (hosszkorlát, HTML és hivatkozás nélkül: a platform domainjéről ne lehessen adathalász levelet küldeni). A levél nem tartalmaz követőképet; megnyitás- és kattintáskövetés kikapcsolva (TD27).
- **Csatolmány vagy hivatkozás** (TD26, javaslat: csatolmány, a hivatkozás későbbi szelet):
  - csatolmány: a PDF base64-ben megy a szolgáltatóhoz; saját felső korlát 10 MB PDF-enként (a Resend korlátja levelenként 40 MB a base64 kódolás után: F9); e fölött a küldés elutasítva, a letöltés marad;
  - hivatkozás: lejáró, visszavonható, kitalálhatatlan token (256 bit, csak a lenyomata tárolva, a privát API tokenjének mintájára), nyilvános, `noindex` letöltő oldal, sebességkorlát, hibára egységes 404; előny a visszavonhatóság és a letöltés naplózása, hátrány a nyilvános végpont és a hivatkozás továbbadhatósága.
- **Küldés:** sorfeladat a `mail` soron, bérlőnkénti méltányossággal; idempotencia-kulcs a kézbesítés azonosítójából (a Resend az azonos kulcsú kérést 24 óráig nem küldi ki újra, eltérő tartalomnál 409-et ad: F9). A válasz `id`-je a `provider_message_id` (SZ8).
- **Állapot** (a Resend webhook-eseményeiből: F9): `queued` → `sent` (`email.sent`: a szolgáltató átvette) → `delivered` (`email.delivered`: a címzett levelezőszervere átvette) | `delayed` (`email.delivery_delayed`) | `bounced` (`email.bounced`: végleges elutasítás) | `complained` (`email.complained`: levélszemétnek jelölve) | `failed` (`email.failed`) | `suppressed` (`email.suppressed`: a cím a szolgáltató tiltólistáján van, a levél nem ment ki). A „kézbesítve” a címzett **szerverének** átvételét jelenti, nem az elolvasást; a felület így is fogalmaz.
- **Webhook:** az `app/` rétegben, aláírás-ellenőrzéssel (`svix-id`, `svix-timestamp`, `svix-signature` fejléc, a nyers törzsre: F9), időablakkal a visszajátszás ellen, az eseményazonosító egyedi (ismétlés hatástalan); a Resend a sikertelen kézbesítést ütemezetten ismétli (F9). Core-esemény viszi a modulhoz (SZ8). Ha a levelező nem Resend (SMTP, `log`), a kézbesítés `sent` állapotnál megáll, és a felület jelzi, hogy állapotkövetés nincs.
- **Visszapattanás és panasz:** a bérlő értesítést kap a felületen; a visszapattant cím bérlői tiltólistára kerül (újraküldés csak a cím javítása után); a panasz platformszintű jelzés is (a feladó-domain hírneve közös). A szolgáltató fiókszintű tiltólistája miatt egy cím minden bérlőnél tiltottá válhat: ennek kezelése (feloldás kérésre) az üzemeltetési runbook része.
- **Újraküldés:** új kézbesítési sor (`attempt_of_delivery_id`), ugyanazzal a PDF-fel; sebességkorlát számlánként és bérlőnként; a korábbi próbálkozások megmaradnak az előzményben.
- **Audit:** `invoicing.invoice.sent` (ki, melyik számla, hány címzett; a cím nem kerül az auditba, csak a kivonata), `invoicing.invoice.delivery_failed`.
- **GDPR:** a címzett e-mail-címe személyes adat lehet; titkosítva tárolódik, a kereséshez kivonat-oszlop van; a kézbesítési napló megőrzési ideje: TD28 (javaslat: 2 év, utána a cím törlése, az állapot megtartása). A bérlő az adatkezelő, a platform adatfeldolgozó, a levélszolgáltató további adatfeldolgozó: az adatfeldolgozói szerződés és az alfeldolgozók listájának egyezése **megerősítendő** (D5). A levél a számlán túl nem tartalmaz személyes adatot.
- **Automatikus küldés kiállításkor** (bérlői beállítás): későbbi bővítés; az első kiadásban a küldés mindig kézi művelet.

## 9. Jogosultságok, csomag, flagek, audit, biztonság

### 9.1 Jogosultságok (javaslat; SZ11)

| Jogosultság | Tulajdonos | Vezető | Pénztáros | Könyvelő | Megjegyzés |
|---|---|---|---|---|---|
| `invoicing.invoices.view` (meglévő) | ✓ | ✓ | – | ✓ | lista, adat, PDF-letöltés |
| `invoicing.invoices.manage` (meglévő) | ✓ | ✓ | – | – | piszkozat |
| `invoicing.invoices.issue` (új) | ✓ | ✓ | – | – | kiállítás, módosító, sztornó; ma a `manage` része, a szétválasztás migrációt kér |
| `invoicing.invoices.send` (új) | ✓ | ✓ | – | – | e-mail-küldés, újraküldés |
| `invoicing.tax-reporting.view` (új) | ✓ | ✓ | – | ✓ | beküldési állapot, NAV-üzenetek, ellenőrzési export |
| `invoicing.own.manage` (új) | ✓ | – | – | – | aktiválás, számlatömb, arculat; megerősített jelszóval |
| `invoicing.nav-credentials.manage` (új) | ✓ | – | – | – | NAV-kulcsok mentése, igazolása, cseréje, visszavonása; megerősített jelszóval és kétfaktoros belépéssel |

A jogosultság minden kérésen ellenőrzött (`ft-security`); a mátrix a [`permissions.md`](../../../permissions.md) `## invoicing` szakaszával együtt változik.

### 9.2 Csomag és korlát (TD24 és TD39 döntve 2026-12-13: minden csomagban, csomagonként havi kerettel; a bekötés, SZ7, elkészült 2026-12-18; TD25 és TD40: figyelmeztet és enged)

> **Döntött állapot (TD24 C variáns, TD39).** A saját számlázó és a számla e-mail-küldése **minden csomagban** benne van; a havi keret: Kezdő 50 kiállított számla + 50 levél, Üzlet 100 + 100, Prémium 500 + 500, Vállalati és Barát korlátlan (`null`). A lenti táblázat és a „Indok” bekezdés az eredeti, **elavult** javaslatot („csak az Üzlettől”, „a Startban nincs”) őrzi a döntés hátteréül; a mérvadó a TD24 és a TD39.

| | Start | Üzlet (12 990 Ft) | Prémium (24 990 Ft) | Barát |
|---|---|---|---|---|
| külső szolgáltató (Billingo, Számlázz.hu) | ✓ (ma is) | ✓ | ✓ | ✓ |
| saját számlázó (`invoicing-own` + országmodul) | – | ✓, havi kerettel | ✓, nagyobb kerettel | ✓ |
| számla e-mail-küldése | – (letöltés igen) | ✓, havi kerettel | ✓, nagyobb kerettel | ✓ |

Indok: a saját számlázó a bérlőnél kiváltja a külső számlázó előfizetését, a platformnál viszont folyamatos költséget és felelősséget jelent (NAV-kapcsolat, megőrzés, támogatás, levélküldés), ezért fizetős csomagba való; a Start csomag belépő ára mellett ez nem fedezhető. A keretek száma üzleti döntésre vár (TD24); előzetes kiindulás: Üzlet 100 kiállított számla és 100 kiküldött levél havonta, a Prémiumban nagyobb (javaslat: 500 és 500), a Startban nincs. A terv a kulcsokat adja (`own_invoices_per_month`, `invoice_emails_per_month`); a számok konfigurálhatók, a végleges értékek változtathatók.

A [D29](../../../operations/owner-decisions.md) (2026-12-15) szerint a nyilvános indulástól nincs Start csomag (Üzlet, Prémium, Vállalati, Barát, 30 napos próba); a „Start” oszlop a tár mai `PlanSeeder`-ét tükrözi, a D29 bevezetésével megszűnik. A Vállalati csomagban a saját számlázó az egyedi ajánlat része. A D29 a számlázó funkció csomagbesorolását nyitva hagyta: erre a kérdésre ez a táblázat a javaslat (TD24).

A keret kimerülése **nem akadályozhatja a jogszabályi kötelezettséget**: sztornó és módosító bizonylat keret nélkül kiállítható; a normál számlára a javaslat a figyelmeztetés és a túllépés jelzése a blokkolás helyett (TD25). Csomagvesztéskor (lejárt próba, visszalépés) a kiállított bizonylatok olvashatók és letölthetők maradnak, a függő NAV-beküldések kimennek, új kiállítás nincs.

### 9.3 Feature flagek és kapcsolók (mind alapból KI)

| Flag / kapcsoló | Hatókör | Mit kapuz |
|---|---|---|
| `invoicing-own.provider` | bérlő | a saját számlázó megjelenik a szolgáltató-választóban, a beállítás és az előnézet elérhető |
| `INVOICING_OWN_ISSUANCE_ENABLED` (konfiguráció) | platform | a tényleges kiállítás; kikapcsolva a preflight nem enged (a Billingo `issuance_enabled` mintája); vészleállító |
| `invoicing-hu.profile` | bérlő | a magyar profil regisztrálása a bérlőnek |
| `invoicing-hu.nav-reporting` | bérlő | NAV-kapcsolat a **teszt**környezettel |
| `INVOICING_HU_NAV_PRODUCTION_ENABLED` (konfiguráció) + `invoicing-hu.nav-production` | platform + bérlő | az **éles** NAV-hoszt; a hoszt-őr (`NavReceiptEndpoint` mintája) enélkül az éles címet elutasítja; **csak tulajdonosi jóváhagyással** |
| `invoicing-hu.foreign-currency` | bérlő | külföldi pénznemű magyar számla (OI16) |
| `invoicing-us.profile` | bérlő | az amerikai profil |
| `invoicing-uk.profile` | bérlő | a brit profil |
| `invoicing.delivery-email` | bérlő | e-mail-küldés |
| `invoicing.delivery-link` | bérlő | hivatkozásos kézbesítés (későbbi szelet) |

Kikapcsolt flagnél az útvonal 404. Magyar bérlőnél **élő kiállítás csak éles NAV-kapcsolattal** lehetséges: a tesztkörnyezetbe beküldött számla nem teljesíti az adatszolgáltatást, ezért valódi bérlő tesztkörnyezettel nem állíthat ki. A tesztkörnyezet a platform mérő-bérlőinek való (13. pont), ahol a bizonylat vízjeles („TESZT – nem számla”), külön tömbben, és nem küldhető.

A pilot **számlakiállítás nélkül fut** (D16): a pilot alatt egyik flag sem kapcsol be éles bérlőnél.

### 9.4 Audit

Auditált műveletek: aktiválás és kikapcsolás; számlatömb nyitása és zárása; arculat módosítása; kiállítás, módosító, sztornó (a mag meglévő eseményei); NAV-kulcsok változása (meglévő); beküldés végállapota (`invoicing.tax_report.accepted` / `.rejected` / `.halted`); kiállítás letiltása és feloldása; letöltés; e-mail-küldés és kudarc; ellenőrzési export; tömeges PDF-export; anonimizálás. Az audit soha nem tartalmaz titkot, e-mail-címet vagy a vevő adatait (csak azonosítót és kivonatot).

### 9.5 A D27, a D28 és a Billingo-adapter integrációja

- **D27:** a saját számlázó a mag kulcsonkénti kerekítését veszi át változtatás nélkül; a `payload` a kulcsonkénti összesítőt és a soronként elosztott értéket is rögzíti; a PDF összesítője a kulcsonkénti érték. A külföldi pénznem forintos ÁFÁjára ugyanez az elv a javaslat (megerősítendő, TD18).
- **D28:** a saját PDF a mag PDF-tárába kerül (SZ3), így a megőrzés, a lejárat utáni törlés, a jogi tartás és a 90 napos export-ablak változatlanul érvényes. **Különbség a külső szolgáltatóhoz képest:** ott a nálunk tárolt PDF elérhetőségi másolat, az eredeti a szolgáltatónál van; a saját számlázónál **a nálunk tárolt PDF az egyetlen eredeti**, a megőrzési kötelezettség pedig a kiállítóé (a bérlőé). Ezért: (a) önkiszolgáló tömeges export kell (8.3), (b) az ÁSZF-nek ki kell mondania, hogy a megőrzés a bérlő kötelezettsége és az export mentése az ő dolga, (c) a D28 „a szolgáltatás alatt + 90 nap” szabályának alkalmazása a saját számlázóra tulajdonosi megerősítést kér, a Számlázz.hu gyakorlata szerinti felső korláttal (13 év): TD29. A beküldött NAV-XML ugyanezt a megőrzést követi.
- **Billingo és Számlázz.hu:** változatlan; a bérlő a szolgáltató-választóban dönt. Váltáskor a régi szolgáltató számlái olvashatók maradnak, sztornójuk és módosításuk az eredeti szolgáltatón fut (a mag mai szabálya). Külső szolgáltatóról a saját számlázóra váltáskor a sorszám-előtag ütközésvédelme kell (5.2); a saját számlázóról külsőre váltáskor a függő NAV-beküldések még kimennek, és a tömb lezárul.
- A külső szolgáltató PDF-je ugyanazzal a letöltő és e-mail-küldő funkcióval kezelhető (8.3–8.4), mert azok a magban vannak.
- A külső szolgáltatónál a NAV-beküldést a szolgáltató végzi; a `TaxReportingStatusDirectory` ott `null`-t ad (a felület „a szolgáltató intézi” szöveget mutat).

### 9.6 Biztonság

- Titkok: 7.2. A NAV-kulcsok, a Resend webhook-titka és a kézbesítési tokenek soha nem kerülnek naplóba, válaszba, `failed_jobs`-ba vagy a tárba.
- Kimenő hívás: a NAV-hoszt rögzített engedélylistából jön (teszt és éles), bérlő által megadott címre a rendszer nem hív; TLS-ellenőrzés kötelező; időkorlát minden hívásra.
- XML: a válasz feldolgozása külső entitások nélkül (`LIBXML_NONET`, a meglévő minta); a kimenő XML író könyvtárral készül, nem szövegfűzéssel.
- PDF: 8.1 (nincs külső erőforrás, kimenet-kódolás, ellenőrzött logó).
- E-mail: 8.4 (csak szöveges bérlői üzenet, címzett- és sebességkorlát, csak kiállított számla).
- Nyilvános letöltő hivatkozás (ha lesz): lenyomatolt token, lejárat, visszavonás, sebességkorlát, egységes 404.
- Bérlő-elkülönítés: minden táblán `tenant_id` és kötelező teszt; a PDF-útvonal a bérlő előtagján; a sorfeladat bérlő-kontextust visz; a platformszintű NAV-forgalomkorlát nem szivárogtat bérlők közti adatot.
- Jogosultság minden kérésen; a beállítás és a kulcskezelés megerősített jelszóval; minden állapotváltó művelet CSRF-védett, sebességkorlátozott és auditált.

## 10. Megfigyelhetőség

- **Állapotoldal a bérlőnek:** a számlalistán a beküldési állapot jelvénye; számlánként az előzmény (beküldés, eredmény, figyelmeztetések, kézbesítések); a beállításnál a kapcsolat állapota (utolsó sikeres hitelesítés, utolsó sikeres beküldés, függő sorok száma, a legrégebbi függő sor kora).
- **Platform admin:** bérlőnkénti és összesített nézet (függő, elutasított, felfüggesztett sorok; a NAV-megszakító állapota; levél-visszapattanások aránya).
- **Naplóesemények** (strukturált, titok és személyes adat nélkül, hibahivatkozással): `invoicing_hu.nav.request_failed`, `invoicing_hu.nav.outage_started` / `_ended`, `invoicing_own.tax_report.halted`, `invoicing_own.issue.sequence_guard`, `invoicing.delivery.bounced`.
- **Mérőszámok** (a meglévő megfigyelési út szerint: [`docs/monitoring.md`](../../../monitoring.md)): a kiállítás és a `DONE` közti idő (medián és 95. percentilis), a függő sorok száma és a legrégebbi kora, a NAV-hívások hibaaránya műveletenként, a PDF-renderelés ideje, a levelek kézbesítési és visszapattanási aránya.
- **Függő PDF:** a fájlsor nélküli bizonylatok száma és a legrégebbi kora mérőszám; 15 percnél régebbi függő PDF és a renderelő-verzió eltérése miatt megállt pótlás riasztás (5.3 pont).
- **Riasztás:** a 7.8 táblázat küszöbei; a platformszintű hiba (séma- vagy verzióhiba) azonnali riasztás.
- **`ft:preflight`:** új ellenőrzések (a szoftverazonosító formája, a NAV-hosztok, az éles kapcsoló és a flag összhangja, a határidő-küszöbök érvényessége, a webhook-titok megléte, ha a kézbesítés be van kapcsolva).
- **Parancsok:** `ft:invoicing-own:verify` (sorszám-folytonosság és lenyomatok ellenőrzése bérlőnként), `ft:invoicing-hu:status` (függő sorok), `ft:invoicing-hu:deadlines` (határidő-figyelő, ütemezve).
- **Runbook** ([`docs/operations/`](../../../operations/README.md)): NAV-kimaradás, felfüggesztett bérlő, 48 órás bejelentés, technikai érvénytelenítés kézi útja, kulcs-kompromittálódás, visszapattanások, sorszám-ellenőrzés hibája.

## 11. Teszt-stratégia

1. **Egység- és modultesztek:** sorszám-kiosztás (egyidejűség valódi MariaDB-n, két kapcsolattal: nincs ismétlés, nincs lyuk; visszagörgetés nem fogyaszt sorszámot), változtathatatlanság (frissítés és törlés kivételt ad), idempotencia (`operation_key` ismétlése ugyanazt a bizonylatot adja), `uncertain` helyreállítás a megszakadt kiállítás minden pontján.
2. **Szerződéses tesztkészlet** az országprofilra (4.4) és a szolgáltatóra (a meglévő adapter-tesztek mintája); a hamis profil és a hamis adóhatóság csak a teszt-névtérben él, élesben nem regisztrálható.
3. **Hamis NAV** (`FakeNavOnlineInvoice`, `Http::fake`-re építve, a valódi tesztkörnyezetben **mért** válaszokból készült rögzített mintákkal): minden művelet, a hibakódok, az időtúllépés, az elveszett tranzakció, a karbantartási mód, a `WARN`/`ERROR` eredmények, a forgalomkorlát késleltetése. A kérés-aláírás tesztje a specifikáció közzétett példaértékeit használja (F3 1.5.1).
4. **XSD-ellenőrzés:** minden generált számla-XML a hivatalos sémával érvényes (a séma rögzített változata a tesztforrások közt).
5. **Aranyfájlok:** a D27 mérési esete (3 × 5 Ft, 27%), vegyes kulcsok, alanyi mentes eladó, magánszemély vevő (a név és cím hiánya az XML-ben), módosító és sztornó lánc.
6. **PDF:** a renderelt PDF szövegkivonatának ellenőrzése a kötelező mezőkre (nem képpontos összevetés); ékezetek; többoldalas tábla; ellenséges bemenet (HTML a tételnévben, túl hosszú szöveg); a „csak bizonylat” profil PDF-jében tiltott kifejezések (pl. „NAV”, „adóhatóság”, „ÁFA”) hiánya.
7. **HTTP-tesztek** minden végpontra: jogosultsági mátrix, bérlő-elkülönítés (idegen számla 404), kikapcsolt flag 404, ország nélküli profil 422.
8. **Kézbesítés:** `Mail::fake` és hamis webhook; aláírás-ellenőrzés (hibás aláírás, lejárt időbélyeg, ismételt esemény); állapotgép; újraküldés; tiltólista.
9. **Valós tesztkörnyezeti mérés** (13. pont): nem a CI része (külső szolgáltatót a CI nem hív), kézi indítású parancs, az eredmény rögzített mintaként kerül a tárba.
10. **Nincs kipróbálva** szakasz minden szelet jelentésében (a projekt szabálya): különösen az éles NAV, a valódi Resend-kézbesítés és a valódi S3 Object Lock.

## 12. Teljesítmény

- Kiállítás: egy rövid tranzakció (sorzárolás a számlatömbön, két beszúrás, egy frissítés); a PDF-renderelés a tranzakción **kívül** fut, hogy a zárolás ne tartson a renderelés idejéig (a közte megszakadt kiállítás kezelése: 5.3 pont). Cél: a kiállítás p95 < 1,5 s 20 tételes számlára a PDF-fel együtt (mérendő az OI3/OI4-ben).
- A számlatömb zárolása bérlőnként sorosít: egy bérlő egyidejű kiállításai várnak egymásra (ez a hézagmentesség ára); bérlők között nincs közös zár.
- NAV: a platformszintű forgalomkorlát (7.4) miatt közös, Redis-alapú limiter végpontonként; számlánkénti beküldésnél a felső határ kb. másodpercenként egy `manageInvoice` az egész platformra. Ha a pilot utáni forgalom ezt megközelíti, a kötegelés (≤ 100 számla kérésenként) a megoldás (OI20). A lekérdezések (`queryTransactionStatus`) ütemezése növekvő időközű, hogy ne fogyasszák a keretet.
- PDF: 200 tételes számla < 5 s és korlátos memória (a munkafolyamat memóriakorlátja alatt); nagyobb számlát az első kiadás elutasít (tételszám-korlát a profilban, javaslat: 500).
- E-mail: a `mail` sor bérlőnkénti méltányossága él; a csatolmány base64-kódolása a sorfeladatban történik, nem a kérésben.
- Listák: a beküldési állapot a számlalistához egy lekérdezéssel csatlakozik (nincs N+1; lekérdezésszám-teszt).
- Egyidejű, külön adatbázis-kapcsolatokon futó kiállítási terheléspróba a mag nyitott feladata is; az OI20 végzi el (a [`docs/load-test.md`](../../../load-test.md) eszközeivel).

## 13. NAV tesztkörnyezet: mérési terv

A Billingo-mérés mintájára: amit a specifikáció nem mond ki egyértelműen, azt a tesztkörnyezetben megmérjük, a nyers választ rögzített mintaként eltesszük (titok és valódi személyes adat nélkül), és a hamis NAV ebből épül. A méréshez **tesztkörnyezeti regisztráció** kell (`onlineszamla-test.nav.gov.hu`), technikai felhasználóval és kulcsokkal; ezt a Tulajdonos hozza létre, és a titkokat a titokkezelő úton adja át, **nem chatben** (TD10: az irány elfogadva 2026-12-13; a Tulajdonos regisztrációja 2026-12-17-re megvolt, a mérés lefutott: a táblázat utolsó oszlopa). A mérést kézi indítású parancsok végzik (`ft:invoicing-hu:probe`, `ft:invoicing-hu:measure`), csak a teszt-hosztra (a hoszt-őr az éles címet elutasítja).

| # | Mit mérünk | Miért | Eredmény (2026-12-17, valódi NAV tesztkörnyezet) |
|---|---|---|---|
| M0 | a legfrissebb magyar interfész-specifikáció (2026.02.12) és az Áfa tv. 10. melléklet 4–5/C. pontjának elolvasása, eltérések a tervtől | az olvasott angol példány dátum nélküli; a melléklet szövege nem volt beolvasható | nem végeztük el: dokumentumolvasás, nem hívásmérés; külön teendő marad |
| M1 | `tokenExchange` a közös szoftverazonosítóval; a token érvényességi ideje a válaszból | a meglévő próba megerősítése az új klienssel | `tokenExchange` `OK`, 0,2–0,5 s; a token érvényessége **5 perc** (`tokenValidityFrom` → `tokenValidityTo`) |
| M2 | `manageInvoice` `CREATE` egy 27%-os forintos számlára, belföldi adóalany vevővel; a `DONE`-ig eltelt idő | alapeset, a lekérdezés ütemezéséhez | `CREATE` 27%-os forintos sor: a `manageInvoice` 0,2–0,4 s alatt `transactionId`-t ad, az első `queryTransactionStatus` (kb. 2,5 s) már `DONE`; egy lekérdezés elég a kis számlához |
| M3 | magánszemély vevő: név és cím nélkül elfogadott; névvel elutasított | 5.6 | nem mértük (a mérőparancs magánszemély vevőt nem küld); marad a hamis NAV szabálya |
| M4 | a D27 esetei (3 × 5 Ft; vegyes kulcsok): ad-e a NAV számítási figyelmeztetést a kulcsonkénti kerekítésre és a soronként elosztott ÁFÁra | 7.9 | a sor ÁFÁja soronként kerekítve (3 × 5 Ft, 27%: 1+1+1 = 3 Ft) és az összesítő ezek összege: **`WARN` `INCORRECT_SUMMARY_CALCULATION_VAT_RATE_VAT_AMOUNT_SUMMARY` és `…_HUF_SUMMARY`** (a kulcs nettójából számolt 4 Ft ≠ 3 Ft); a kulcsonkénti ÁFA (4 Ft) soronként elosztva (1+1+2) **figyelmeztetés nélkül `DONE`** (a sorszintű eltérést a NAV nem jelzi); vegyes kulcsú számla (27/18/5%, kulcsonként egy sor) figyelmeztetés nélkül `DONE` |
| M5 | alanyi adómentes eladó számlája: a helyes `vatRate` ág és esetkód | SZ4 | alanyi adómentes eladó, `AAM` kód, 0% ÁFA: figyelmeztetés nélkül `DONE`; ugyanazzal az adószámmal 27%-os sor is `DONE` (a teszt nem veti össze az eladó ÁFA-státuszát); azonos eladó és vevő adószám: `WARN` `SUPPLIER_CUSTOMER_MATCH_TAXPAYER` |
| M6 | hibás vevőadószám, nem létező adószám: `ERROR` vagy `WARN` | 6.3 | nem létező (nem élő) vevő adószám: **`WARN` `INCORRECT_HEAD_DATA_CUSTOMER_TAXPAYERID`** („Hibás adószám. A vevő nem élő adózó!”), a számla `DONE`; hibás formátumú adószámot nem mértünk |
| M7 | `MODIFY` és `STORNO`: `modificationIndex`, sorhivatkozások, az eredeti `DONE` előtti beküldés viselkedése | 5.4, 7.5 | **eltérés az OI13-tól:** a `MODIFY`/`STORNO` XML `lineOperation` értéke minden sorban `CREATE` kell legyen (`MODIFY` → `ERROR` `INVALID_LINE_OPERATION`), a `lineNumber` az okirat saját sorszáma **1-től** (az eredeti folytatása → `ERROR` `LINE_NUMBER_NOT_SEQUENTIAL`), a lánc folytatólagos száma a `lineNumberReference`-ben megy (már létező szám → `ERROR` `INVOICE_LINE_ALREADY_EXISTS`); így a módosító és a sztornó `DONE`; második módosító `modificationIndex=2`: `DONE`; ismételt index: `ERROR` `MODIFICATION_INDEX_NOT_UNIQUE`; kihagyott index (5): `INFO` `MODIFICATIONINDEX_SEQUENCE_INCOMPLETE`, `DONE`; az eredeti `DONE` előtt (1 s-mal a beküldése után) küldött módosító is `DONE` lett (a teszt gyors; élesben a sorrend védelme marad) |
| M8 | elveszett válasz szimulációja: `queryTransactionList` és a `returnOriginalRequest` szerinti párosítás | 7.5/4 | a `queryTransactionList` 6 órás ablakban 31 tranzakciót adott egy oldalon; a `queryTransactionStatus` `returnOriginalRequest=true` mellett az `originalRequest` a beküldött `invoiceData` base64 alakja, benne a számlaszámmal: **a számlaszám szerinti párosítás a valódi NAV-on működik**; a mérőparancs a hálózati időtúllépést (a kérés nem ért célba / a válasz elveszett) a `queryInvoiceCheck` és ez a párosítás alapján egyeztetve kezeli, a hálózati hibát magát a hamis NAV szimulálja (a valódi NAV-on nem idéztük elő) |
| M9 | ismételt számlaszám beküldése; `queryInvoiceCheck` létező és nem létező számlára; a számlaszám megengedett karakterei és hossza | 5.2 | ismételt számlaszám: a `manageInvoice` elfogadja, **a `queryTransactionStatus` `ABORTED` `INVOICE_NUMBER_NOT_UNIQUE`** („A megadott számla sorszámmal már történt adatszolgáltatás.”); `queryInvoiceCheck`: létező számra `true`, nem létezőre `false`; a `OI11-yymmddHHMMSS-nnn` alakú (kötőjeles, 21 karakteres) szám elfogadott, további karakterkészletet nem mértünk |
| M10 | forgalomkorlát: mely v3 végpontokon él, a késleltetés mértéke, van-e hibakód | 7.4 | nem mértük (nincs forgalomkorlát-hibakód a mérés során; célzott terhelés nem volt) |
| M11 | hitelesítési hibák (rossz jelszó, rossz aláírókulcs, rossz cserekulcs, más adószám): a pontos hibakód és HTTP-státusz | a `halted` besorolás | nem végezhető el a stack titokkezelése mellett: rossz jelszóhoz vagy kulcshoz a tárolt titkot kellene megváltoztatni; a Tulajdonos kérésére külön próbafiókkal pótolható |
| M12 | `electronicInvoiceHash` SHA3-512 lenyomattal, `completenessIndicator=false` mellett; hibás formátumú lenyomat | 7.6 | az `electronicInvoiceHash` `cryptoType="SHA3-512"` attribútummal és 128 hexa jegyű értékkel `completenessIndicator=false` mellett `DONE`, figyelmeztetés nélkül; **a hibás formátumú érték (`ABC123`) is `DONE`** (a teszt a lenyomatot nem érvényesíti; a séma szabad szöveg, legfeljebb 512 karakter) – a SHA3-512 megerősítése a teszttel nem lehetséges (TD16) |
| M13 | a `timestamp` tűrése és az `INVALID_TIMESTAMP`; ismételt `requestId` | 7.4 | a kérés időbélyege a múltban 2 óráig, a jövőben +1 óráig elfogadott; 24 óra eltérésnél **400 `INVALID_TIMESTAMP`** („Érvénytelen kérés időbélyeg!”); ismételt `requestId`: **400 `REQUEST_ID_NOT_UNIQUE`** („A megadott kérés azonosítója már létezik!”) |
| M14 | külföldi pénznemű számla árfolyammal és forintos ÁFÁval (az OI16 előtt) | 6.5 | lefutott 2026-12-17-én a TESZT hoszton (`ft:invoicing-hu:measure foreign` és `foreign-rounding`, `--currency`, `--rate`, `--rate-source`): **EUR, 366,2 árfolyam, három sor (27%, 5%, 18%), nagyobb összegekkel: `DONE` (tranzakció `5MDJY6AOBJ8S5384`), összegeltérés-figyelmeztetés nélkül**; a `currencyCode`, az `exchangeRate` (hat tizedes) és a `…HUF` mezők elfogadottak, az árfolyam alakja és a forintos egész összegek rendben. **Mikro-összegű eset** (3 × 0,05 EUR 27%-on és 0,17 EUR 5%-on, árfolyam 366,2 EUR-ra, 391 USD-re; tranzakciók `5MDJYB5P9XRVST9Y` és `5MDJYG64YBDFNCAO`): `DONE`, de **`WARN` `INCORRECT_SUMMARY_CALCULATION_VAT_RATE_VAT_AMOUNT_HUF_SUMMARY`** („az áfa-mértékhez tartozó nettó összegből és az alkalmazott adó mértékből számított áfaösszeg forintban eltér a forintban feltüntetett áfaösszegtől”): a NAV a kulcs forintos nettójából (nettó × kulcs) számol, a rendszer pedig a külföldi pénznemű, centre kerekített ÁFA átváltását adja; néhány centes tételnél a kettő több forinttal eltér. Sor szintű figyelmeztetés nem volt. A többi üzenet a mérőparancs vevő-adószám-beállításából jön (azonos eladó/vevő, nem létező vevő adószám), nem összegből |
| M15 | 100 tételes és 500 tételes számla mérete, szükséges-e tömörítés | 12. | 100 sor (78 KB XML): 0,5 s, `DONE` 2,8 s; 500 sor (380 KB): 0,7 s, 3,1 s; 2000 sor (1,5 MB): 3,3 s, 5,6 s; 5000 sor (3,8 MB, 5 MB kérés): **11,5 s** a `manageInvoice` válasza, `SAVED` majd `DONE` 16,4 s alatt – tömörítés nem kellett; a kliens 15 s-os időkorlátja a 5000 soros számlánál már határeset |
| M16 | bejövő digest: `queryInvoiceDigest` `INBOUND` ugyanazzal a technikai felhasználóval, ablak- és oldalkorlát, jogosultsági hiba | OI21a–b | a `INBOUND` lekérdezés a teszt-felhasználóval működik, az egy napra kért digest a címünkre kiállított számlát (`CREATE`, `NORMAL`) adta; az `invoiceIssueDate` ablak `dateTo − dateFrom` legfeljebb **35 nap** (36 napos zárt ablak `OK`, 37 napos **400 `BAD_QUERY_PARAM_RANGE_EXCEEDED`**, „A lekérdező paraméter által meghatározott intervallum hossza legfeljebb 35 nap lehet.”); az oldalméretet és a jogosultsági hibát nem mértük (kevés számla; a teszt-felhasználónak megvolt a lekérdezési joga) |

Amit a tesztkörnyezet **nem igazol**: az éles regisztráció és kulcsok működése; a karbantartási mód és a valódi kimaradás; a NAV kockázatelemzésének reakciója; a jogi megfelelés. Külön **mérendő próbafiókon** (ha van kulcs): a Számlázz.hu ÁFA-kerekítése és külföldi pénznem-kezelése (a D28 nyitott pontja); enélkül a könyvelő válasza a forrás.

## 14. Bevezetési terv

1. **Tulajdonosi döntések** (TD1, TD2, TD3, TD8, TD24 elfogadva 2026-12-13, ezzel az OI0a és az OI0b indulhat; TD10 és TD12 részben: az OI7 és az OI11 blokkolt, lásd az [`owner-decisions.md`](owner-decisions.md) elejét). A fejlesztés a pilot alatt, kikapcsolt flag mögött folyik (TD3).
2. **Alapok flag mögött** (OI0–OI5): szerződések, modulváz, sorszám, bizonylat, PDF, módosító/sztornó; hamis országprofillal tesztelve. Élesben semmi nem látszik.
3. **Magyar profil és NAV tesztkörnyezet** (OI6–OI11): profil, kliens, XML, beküldés, mérés. A mérés eredménye visszahat a tervre (a `design.md` 13. pontjának táblája eredményoszlopot kap).
4. **Megfelelés és kézbesítés** (OI12–OI15): ellenőrzési export, dokumentáció, e-mail.
5. **Belső éles próba:** a platform saját bérlője (vagy a Tulajdonos saját cége) éles NAV-kapcsolattal, kis számú valódi számlával; **csak a Tulajdonos kifejezett jóváhagyásával**, a könyvelő és a jogász válaszai (D5, D6) után, a go-live ellenőrzőlista új pontjai szerint. Ez az első pont, ahol éles NAV-hívás történik.
6. **Korlátozott bevezetés:** bérlőnként, flaggel, aktiválási varázslóval; az első hetekben napi ellenőrzés (függő sorok, elutasítások).
7. **USA-profil, külföldi pénznem, bővített hatókör** (OI16, OI17 és a 6.2 elutasított ágai): külön döntés és megerősítés után.

Visszalépés: a `INVOICING_OWN_ISSUANCE_ENABLED` kikapcsolása azonnal megállítja az új kiállítást; a már kiállított bizonylatok érvényesek maradnak, a függő beküldések tovább futnak (a beküldést **nem** szabad leállítani, mert a kötelezettség fennáll). Séma-visszalépés nincs (csak bővítő migrációk); a kék-zöld telepítés előző kiadása az új táblákat nem használja (a `compat` CI-lépés ellenőrzi).

Kiadási ellenőrzés: a PDF-renderelő könyvtár verzióját emelő kiadás előtt a függő PDF-ek száma nulla kell legyen (az `ft:invoicing-own:verify` jelzi; 5.3 pont).

A pilot alatt a funkció **nem kapcsol be**; a pilot bérlők számlái a szolgáltató saját felületén készülnek (D16).

## 15. Kockázatok

| # | Kockázat | Hatás | Kezelés |
|---|---|---|---|
| K1 | jogi megfelelés hiánya (a rendszer „számlázó program”: dokumentáció, export, sorszám, adatszolgáltatás) | bírság a bérlőnek, hírnévkár, felelősség | szűk első hatókör; flag; jogi és könyvelői megerősítés az éles próba előtt; a megerősítendő pontok listája (TD) |
| K2 | sorszámhiba (lyuk, ismétlés) | jogsértés, NAV-elutasítás | tranzakciós kiosztás, egyedi indexek, egyidejűségi teszt, napi ellenőrző parancs |
| K3 | elmaradt vagy késett adatszolgáltatás | bírság a bérlőnek | azonnali sorfeladat, határidő-figyelő, riasztás, kiállítás-tiltás, runbook a kézi útra |
| K4 | a NAV interfész vagy séma változása (2026-ban új specifikáció-kiadások és új közös séma jelent meg) | a beküldés megáll | a séma rögzített változata, verziófigyelés a runbookban, a `softwareDevContact` élő postafiók, tesztkörnyezeti mérés minden NAV-kiadás után |
| K5 | kulcsok kiszivárgása | más nevében végzett adatszolgáltatás | titkosítás, redakció, jogosultság, rotáció, audit; a bérlő a NAV felületén visszavonhat |
| K6 | a platformszintű forgalomkorlát (egy IP) | torlódás csúcsidőben | közös limiter, kötegelés, mérés (M10) |
| K7 | PDF-könyvtár (licenc, PHP 8.5, teljesítmény, sérülékenység) | késés, jogi kockázat | mérés két jelölttel, interfész mögött cserélhető |
| K8 | a nálunk tárolt PDF az egyetlen eredeti | adatvesztésnél a bérlő nem tud megfelelni | mentés (meglévő), lenyomat-ellenőrzés, önkiszolgáló export, ÁSZF; a valódi visszaállítási próba (D17) a bevezetés előfeltétele |
| K9 | levélküldés: hírnév, adathalászat, téves címzett | a feladó-domain tiltólistára kerül; adatvédelmi incidens | rögzített sablon, korlátok, tiltólista, panaszfigyelés, címzett-megerősítés a felületen |
| K10 | a „csak bizonylat” profil félreérthető (a bérlő azt hiszi, megfelel a helyi szabályoknak) | jogi kockázat a bérlőnél | egyértelmű közlés mindenhol, jogi átnézés, adótanácsadói megerősítés országonként |
| K11 | árfolyam hibás alkalmazása | hibás forintos ÁFA | a bérlő nyilatkozata, tárolt forrás és nap, kézi felülbírálás, könyvelői megerősítés |
| K12 | két számlázó párhuzamos használata (váltás) | sorszám-ütközés, kettős számla | egy aktív szolgáltató (meglévő szabály), előtag-ellenőrzés, `queryInvoiceCheck` |
| K13 | a terv terjedelme (20 szelet) | elhúzódás | szeletenként szállítható; az USA-profil és a külföldi pénznem leválasztható |
| K14 | a bizonylatok, PDF-ek, NAV-XML-ek és az aktiválási bizonyíték adatéletciklusa nincs eldöntve (a bérlőtörlés ma csak az exportokat és a beállítás-sort törli; a bérlő sora a bizonylatok miatt nem törölhető) | a törlési és adatkiadási kérés kézi, a tárolt adat határidő nélkül nő, a megőrzési kötelezettség és a GDPR viszonya jogilag nyitott | **nyitott kapu az éles használat előtt** (TD29, P10j, D5; a döntés a Tulajdonosé a jogi megerősítés után); részletek: `docs/modules/InvoicingOwn/details.md` „Nyitott kapu: a bizonylat adatainak életciklusa” |

## 16. Nyitott és megerősítendő pontok összefoglalva

Jogi, adózási és könyvelői megerősítést kér (ügynök nem dönti el; a tulajdonosi listában részletesen): a számlázó program bejelentési és nyilvántartási kötelezettségei (TD14); a sorszám évenkénti újrakezdése és a több tömb (TD9); az elektronikus számla minősítése, a vevő beleegyezése és a lenyomat szerepe (TD15, TD16); a kiállítás tiltása saját oldali hiba esetén (TD13); az árfolyamszabály és a forintos ÁFA kerekítése (TD18); a készpénzes kerekítés (TD20); a mentességi szövegek (TD21); az ellenőrzési export formátuma (TD19); a megőrzés a saját számlázónál (TD29); a kézbesítési napló megőrzése és az alfeldolgozók (TD28); az USA-profil mezői és közlése (TD23); a felelősség megosztása az ÁSZF-ben (TD30); a mulasztási bírság mértéke.

Új nyitott tétel (TD35): a Tulajdonos support rendszert szeretne mérlegelni (GitHub-alapú, újhullámos, Rust-alapú megoldások); a kiválasztás külön kutatás és döntés, a saját számlázót nem blokkolja.

Mérendő: a 13. pont táblája (M0–M15), a PDF-könyvtárak (OI3), a Resend valódi kézbesítése és webhookja éles fiókkal, a valódi S3 Object Lock (a D28 nyitott pontja).

## 17. Források (olvasva 2026-12-12)

| # | Forrás | Mire |
|---|---|---|
| F1 | 2007. évi CXXVII. törvény az általános forgalmi adóról, Nemzeti Jogszabálytár: <https://njt.jog.gov.hu/jogszabaly/2007-127-00-00> (az oldalon jelölt változat: 2026.12.01.) | 80. §, 80/A. §, 159. §, 163. §, 165. §, 168. § (2), 168/A. §, 169. §, 170. §, 172. §, 175. §. **A 10. számú melléklet szövege nem volt beolvasható.** |
| F2 | 23/2014. (VI. 30.) NGM rendelet a számla és a nyugta adóigazgatási azonosításáról: <https://njt.jog.gov.hu/jogszabaly/2014-23-20-2X> (változat: 2026.01.01.) | 2. §, 8. §, 9–10. §, 11. § (üres), 11/A. §, 13/A. §, 13/B. §, 17–19. § |
| F3 | NAV: „Online Invoice System 3.0 Interface Specification” (angol, dátum nélküli példány) a NAV hivatalos tárából: <https://github.com/nav-gov-hu/Online-Invoice/tree/master/docs/API%20docs/en>; a mappában 2026.02.12-i kiadás is van, a magyar változat: <https://github.com/nav-gov-hu/Online-Invoice/tree/master/docs/API%20docs/hu> | a folyamat, az aláírás, a token, a korlátok, a hibakódok, a módosítás, a technikai érvénytelenítés, az elektronikus számla |
| F4 | NAV sémák: <https://github.com/nav-gov-hu/Online-Invoice/tree/master/src/schemas/nav/gov/hu/OSA> (`invoiceApi.xsd`, `invoiceBase.xsd`, `invoiceData.xsd`, `invoiceAnnulment.xsd`, `CHANGELOG_3.0.md`) | típusok, minták, felsorolások |
| F5 | NAV: „A számlakibocsátók számlaadat-szolgáltatása” (2021-01-04): <https://nav.gov.hu/print/ado/afa/A_szamlakibocsatok_sz20201231> | kör, határidő, magánszemély vevő adatai, bírság |
| F6 | NAV: „Az Online Számla rendszer használata” (2024-08-03): <https://nav.gov.hu/print/Elethelyzetek-adozasa/vallalkozas/Regisztracio-az-Online-Szamla-rendszerben> | regisztráció, felhasználók, tesztkörnyezet |
| F7 | NAV: tájékoztató az adatszolgáltatás 2021-es kiterjesztéséről (2020-12-16): <https://nav.gov.hu/print/ado/afa/Online_Szamla__Marciu20201216> | kör, kivételek, regisztrációs határidő |
| F8 | NAV: „Számlázó programmal szembeni jogszabályi követelményeket érintő gyakori kérdések-válaszok” (2014-10-18): <https://nav.gov.hu/print/ado/afa/Szamlazo_programmal_s20141018> | a bejelentés régi szabálya (ma megerősítendő) |
| F9 | Resend dokumentáció: <https://resend.com/docs/dashboard/webhooks/event-types>, <https://resend.com/docs/dashboard/webhooks/verify-webhooks-requests>, <https://resend.com/docs/api-reference/emails/send-email>, <https://resend.com/docs/dashboard/emails/idempotency-keys>, <https://resend.com/docs/webhooks/retries-and-replays.md> | események, aláírás, csatolmánykorlát, idempotencia |
| F10 | NAV tár, README: <https://github.com/nav-gov-hu/Online-Invoice> | környezetek címei, a specifikáció kiadásai |
| F11 | NAV közös sémák tára: <https://github.com/nav-gov-hu/Common> | új közös séma (NTCA 2.0, kiadásra jelölt, 2026) |

A források egy része hosszú oldal, amelyet az olvasó eszköz részben kivonatolt; ahol a terv szó szerinti jogszabályszövegre épít, ott a megvalósító szelet a hivatkozott szakaszt újra elolvassa (ez minden NAV-szelet első lépése), és eltérés esetén a tervet javítja. A másodlagos forrásokból és a megvalósítói jegyzetből származó állításokat a terv nem vette át ellenőrzés nélkül: a jegyzet két pontja (a magánszemély vevőnek kiállított számla nem tartozik a körbe; a határidő 4 naptári nap) a hivatalos források szerint **nem érvényes** a számlázó programra (7.1).
