# InvoicingNavIncoming modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/InvoicingNavIncoming/AGENTS.md`](../../../modules/InvoicingNavIncoming/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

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
- Az `APP_KEY` rotáció hatása a titkosított NAV hitelesítőadatokra korábban nem volt dokumentálva; 2026-12-05 óta: [`docs/app-key-rotation.md`](../../app-key-rotation.md) (előző kulcsokkal a hitelesítők olvashatók maradnak; kulcs nélkül a bérlőnek újra meg kell adnia őket; az újratitkosító parancs még nincs).
- Bejövő számlák letöltése és feldolgozása.
