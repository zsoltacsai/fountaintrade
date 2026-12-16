# InvoicingHu modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a saját számlázó). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A magyar országprofil (`invoice-country-profile`) a saját számlázóhoz: kötelező adattartalom (Áfa tv. 169. §), az első kiadás hatóköre (TD8), kötelező szövegek, sablon-címkék és a kiállítás előtti ellenőrzés. A NAV-kliens alapja (OI7: aláírás, hoszt-őr, `tokenExchange`, `queryTaxpayer`, kulcskezelés) megvan, a beküldés nem (OI8–OI11): a profil `reporter()`-e olyan megvalósítás, amely minden műveletre `ReportingUnavailable`-t dob, a `readiness()` pedig mindig jelzi, hogy az adatszolgáltatás nem elérhető, ezért magyar számla nem állítható ki (fail-closed) az OI7–OI11 szeletekig.

## Szabályok

- A profil csak akkor kerül az országprofil-nyilvántartásba (`InvoiceCountryProfile::TAG`), ha az `INVOICING_HU_PROFILE_ENABLED` platformkapcsoló BE van (alapból KI); a `invoicing-hu.profile` bérlői flag nélkül a `readiness()` `profile_flag_disabled` hibát ad, és a saját számlázó nem aktiválható (`profile_not_enabled`).
- A `validate()` tiszta (nincs hálózat, adatbázis): hatókörön kívüli ügyletre mezőszintű hibakódot ad, nem találgat. A hálózati ellenőrzés (adószám-lekérdezés) és a 8 napos határidő a `HungarianIssuanceAdvisor` figyelmeztetése, nem tilt.
- A kötelező szövegek fordítási kulcsként a profilban vannak (hu és en); a jogszabályi hivatkozás tartalmát a könyvelő hagyja jóvá (TD21).
- Ez a modul nem hivatkozhat az `invoicing-own` és az `invoicing-nav-incoming` névterére (phpat). Titkot csak a függő NAV-kulcsok táblájában tárol (titkosítva, bérlő-hatókörű modellel, 24 óra után törlődik); az aktív kulcsokat az `NavTechnicalUserSettingsDirectory` kezeli.
- NAV-hívás kizárólag a `NavEndpoint` hoszt-őrön át, a bérlő címet nem adhat meg; az éles környezet az `INVOICING_HU_NAV_PRODUCTION_ENABLED` kapcsoló nélkül kivétel, hálózati kérés előtt. A kulcskezelés minden belépési pontja a `NavKeyManager`: `invoicing-hu.nav-reporting` flag, csomag, `invoicing.nav-credentials.manage` (nem az `invoicing.own.manage`), magyar eladó, kétfaktoros belépés és jelszó (TD11); az aktív kulcs visszavonható (`revoke`, auditált); a szoftveradat (`NavSoftware::assertUsable`: 18 karakteres `softwareId`, helyőrző csak a teszt-környezetben) minden kérés előtt ellenőrzött; a titkok nem kerülnek válaszba, naplóba, kivételüzenetbe, munkamenet-flashbe.

## Szerződés-igény

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/InvoicingHu/` alatt vannak. **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingHu/details.md).
- A terv: [`docs/modules/Invoicing/own-invoicer/`](../../docs/modules/Invoicing/own-invoicer/design.md) (6. pont, OI6 a `slices.md`-ben).
