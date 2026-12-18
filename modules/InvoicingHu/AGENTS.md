# InvoicingHu modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a saját számlázó). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A magyar országprofil (`invoice-country-profile`) a saját számlázóhoz: kötelező adattartalom (Áfa tv. 169. §), az első kiadás hatóköre (TD8), kötelező szövegek, sablon-címkék és a kiállítás előtti ellenőrzés. A NAV-kliens alapja (OI7: aláírás, hoszt-őr, `tokenExchange`, `queryTaxpayer`, kulcskezelés) és a számla-XML építése (OI8: `InvoiceDataBuilder`, a rögzített hivatalos XSD-vel ellenőrizve) megvan, a beküldés (OI10: `NavInvoiceReporter`: `manageInvoice`, eredménylekérdezés, elveszett tranzakció keresése, hibabesorolás, platformszintű limiter és megszakító) hamis NAV-val kész, de valódi NAV-mérés nincs (OI11): a `readiness()` ezért továbbra is mindig jelzi, hogy az adatszolgáltatás nem elérhető, és magyar számla nem állítható ki (fail-closed) az OI11-ig.

## Szabályok

- A profil csak akkor kerül az országprofil-nyilvántartásba (`InvoiceCountryProfile::TAG`), ha az `INVOICING_HU_PROFILE_ENABLED` platformkapcsoló BE van (alapból KI); a `invoicing-hu.profile` bérlői flag nélkül a `readiness()` `profile_flag_disabled` hibát ad, és a saját számlázó nem aktiválható (`profile_not_enabled`).
- A `validate()` tiszta (nincs hálózat, adatbázis): hatókörön kívüli ügyletre mezőszintű hibakódot ad, nem találgat. A hálózati ellenőrzés (adószám-lekérdezés) és a 8 napos határidő a `HungarianIssuanceAdvisor` figyelmeztetése, nem tilt.
- A kötelező szövegek fordítási kulcsként a profilban vannak (hu és en); a jogszabályi hivatkozás tartalmát a könyvelő hagyja jóvá (TD21).
- Ez a modul nem hivatkozhat az `invoicing-own` és az `invoicing-nav-incoming` névterére (phpat). Titkot csak a függő NAV-kulcsok táblájában tárol (titkosítva, bérlő-hatókörű modellel, 24 óra után törlődik); az aktív kulcsokat az `NavTechnicalUserSettingsDirectory` kezeli.
- NAV-hívás kizárólag a `NavEndpoint` hoszt-őrön át, a bérlő címet nem adhat meg; az éles környezet az `INVOICING_HU_NAV_PRODUCTION_ENABLED` kapcsoló nélkül kivétel, hálózati kérés előtt. A kulcskezelés minden belépési pontja a `NavKeyManager`: `invoicing-hu.nav-reporting` flag, csomag, `invoicing.nav-credentials.manage` (nem az `invoicing.own.manage`), magyar eladó, kétfaktoros belépés és jelszó (TD11); az aktív kulcs visszavonható (`revoke`, auditált); a szoftveradat (`NavSoftware::assertUsable`: 18 karakteres `softwareId`, helyőrző csak a teszt-környezetben) minden kérés előtt ellenőrzött; a titkok nem kerülnek válaszba, naplóba, kivételüzenetbe, munkamenet-flashbe.
- A számla-XML (`Nav\Xml\InvoiceDataBuilder`) csak az `InvoiceData` új, `Normal` típusú bizonylatát építi; a hatókörön kívüli bizonylatra `InvoiceDataUnbuildable`-t dob (a hibakódok mezőnevek és kódok, szöveget és személyes adatot nem tartalmaznak), nem állít elő részleges XML-t. Magánszemély vevő neve és címe nem kerül az XML-be; a felhasználói szöveg kimenet-kódolt és vezérlőkarakter-mentes (`NavText`). A tesztekben a rögzített NAV-sémák (`tests/Nav/Xml/schema/`) tartalma lenyomattal védett: csere csak a `SOURCES.md` és a lenyomat együttes, tudatos módosításával.
- Külföldi pénznem (OI16): az `invoicing-hu.foreign-currency` flag és az `exchange_rate` szabályok nélkül a profil csak forintot fogad; az árfolyamot a bérlő nyilatkozata alapján oldja fel a `HungarianExchangeRateResolver`, csendes alapérték nincs; a hivatalos (MNB/EKB) alap bejelentés nélkül nem választható, a forintos ÁFA kulcsonként számolt. A betöltő (`INVOICING_HU_RATE_IMPORT_ENABLED`) alapból KI; az árfolyam napja, a hétvégi árfolyam és a kerekítés alapja könyvelői megerősítésre vár.
- Bejövő számlák felülete (OI21b): a lista és a részletek Inertia-oldalak (`invoicing/hu/incoming/*`) és JSON ugyanazon az útvonalon; a nézet csak olvas (NAV felé semmit nem küld, nincs író művelet); a menüpont a flaggal és a `view` jogosultsággal látszik; új szövegek a `incoming.php` hu és en fájljában, literális kulcsokkal.
- Bejövő számlák (OI21a): az `invoicing-hu.incoming-invoices` flag és a `hasModule('invoicing')`, a bérlő és a jogosultság (`invoicing.incoming-invoices.view`/`.sync`) minden belépési ponton kötelező. A számla- és eladóadat, valamint a kulcsok nem kerülnek naplóba, auditba, hibaüzenetbe vagy válaszba; a nyers XML csak titkosítva (`APP_KEY`) és a bérlő-előtagos tár-kulcson él, és a válaszok nem adják ki. A szinkron csak ablakokra bontva (≤ 35 nap), idempotensen és a megszakító mögött hív; új tábla csak bérlő-azonosítóval és összetett külső kulccsal.

## Szerződés-igény

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/InvoicingHu/` alatt vannak. **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingHu/details.md).
- A terv: [`docs/modules/Invoicing/own-invoicer/`](../../docs/modules/Invoicing/own-invoicer/design.md) (6. pont, OI6 a `slices.md`-ben).
