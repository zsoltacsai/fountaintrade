# InvoicingNavIncoming modul – ügynöki leírás

## Felelős

- Ügynök: **Invoicing** (a NAV Online Számla bejövő oldalának előkészítése). A `Contracts`, a közös események és a Core változtatása az **Architekt** feladata.

## Cél

A NAV Online Számla technikai felhasználójának beállítása magyar (`countryCode=HU`) bérlőknek és a NAV sandbox kapcsolat ellenőrzése `tokenExchange` kéréssel. A modul számlát nem olvas és nem küld; bejövő számla letöltése nincs megvalósítva.

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `GET/PUT /app/invoicing/nav-incoming/settings` és `POST .../settings/test-connection` (`invoicing.nav-incoming.settings`, `.settings.save`, `.settings.test-connection`); `invoicing.invoices.manage` jogosultság és szerveroldali HU-ellenőrzés (nem HU bérlőnek 404).
- A technikai hozzáférés (belépési név, jelszó, adószám, aláírókulcs, cserekulcs) az Invoicing modul `NavTechnicalUserSettingsDirectory` szerződésén át, titkosítva tárolódik; a felület csak azt jelzi, hogy be van-e állítva, a titkot nem adja vissza. Üresen hagyott mező a mentett értéket megtartja.
- A `NavOnlineInvoiceTokenExchange` a konfigurált sandbox URL-re (`config/invoicing-nav-incoming.php`, `sandbox_url`) küld `tokenExchange` kérést; a felületen megjelenő alap URL ugyanebből a konfigurációból származik.
- A `test-connection` útvonal a `nav-sandbox` rate limiteren (10 kérés/perc felhasználónként) át fut.
- A hitelesítő adatok kulcsai (`signing_key`, `exchange_key`) a log-redakció listáján szerepelnek.
- Nincs feature flag és nincs saját tábla.

## Nyilvános szerződések

- Nincs saját szerződés; az Invoicing `NavTechnicalUserCredentials` és `NavTechnicalUserSettingsDirectory` szerződését használja. A `ReceiptData` modul ugyanezt a hozzáférést használja az eNyugta sandbox hitelesítéshez.

## Kiadott és figyelt események

- Nincs.

## Nyitott feladatok

- A hitelesítő adat mentésének audit eseménye (külön döntést igényel).
- Az `APP_KEY` rotáció hatása a titkosított NAV hitelesítőadatokra nincs dokumentálva.
- Bejövő számlák letöltése és feldolgozása.

## Szerződés-igények

- Nincs.

## Átadási napló

Újabb bejegyzés kerüljön felülre.

### 2026-12-04, Claude, QA javítások a #74-en
- Készült: `AGENTS.md` és `CHANGELOG.md` pótolva; a sandbox alap URL a konfigurációból jön; a `test-connection` útvonal `throttle:nav-sandbox` mögé került.
- Kipróbálva: a modul tesztjei és a teljes helyi CI (lásd `docs/handoff-log.md`). NAV sandbox hívás nem történt, a sandbox kapcsolat éles NAV-felhasználóval nincs kipróbálva.
- Következő: a mentés audit eseménye és az `APP_KEY` rotáció dokumentálása külön döntés után.
