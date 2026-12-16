# InvoicingHu modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a saját számlázó). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A magyar országprofil (`invoice-country-profile`) a saját számlázóhoz: kötelező adattartalom (Áfa tv. 169. §), az első kiadás hatóköre (TD8), kötelező szövegek, sablon-címkék és a kiállítás előtti ellenőrzés. NAV-hívás ebben a szeletben (OI6) nincs: a profil `reporter()`-e olyan megvalósítás, amely minden műveletre `ReportingUnavailable`-t dob, a `readiness()` pedig mindig jelzi, hogy az adatszolgáltatás nem elérhető, ezért magyar számla nem állítható ki (fail-closed) az OI7–OI11 szeletekig.

## Szabályok

- A profil csak akkor kerül az országprofil-nyilvántartásba (`InvoiceCountryProfile::TAG`), ha az `INVOICING_HU_PROFILE_ENABLED` platformkapcsoló BE van (alapból KI); a `invoicing-hu.profile` bérlői flag nélkül a `readiness()` `profile_flag_disabled` hibát ad, és a saját számlázó nem aktiválható (`profile_not_enabled`).
- A `validate()` tiszta (nincs hálózat, adatbázis): hatókörön kívüli ügyletre mezőszintű hibakódot ad, nem találgat. A hálózati ellenőrzés (adószám-lekérdezés) és a 8 napos határidő a `HungarianIssuanceAdvisor` figyelmeztetése, nem tilt.
- A kötelező szövegek fordítási kulcsként a profilban vannak (hu és en); a jogszabályi hivatkozás tartalmát a könyvelő hagyja jóvá (TD21).
- Ez a modul nem hivatkozhat az `invoicing-own` és az `invoicing-nav-incoming` névterére (phpat); titkot nem tárol.

## Szerződés-igény

- Nincs.

## Részletek és napló

A hosszú részek a `docs/modules/InvoicingHu/` alatt vannak. **Munka előtt olvasd el:**

- [`details.md`](../../docs/modules/InvoicingHu/details.md).
- A terv: [`docs/modules/Invoicing/own-invoicer/`](../../docs/modules/Invoicing/own-invoicer/design.md) (6. pont, OI6 a `slices.md`-ben).
