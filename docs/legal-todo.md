# Jogi dokumentumok – nyitott feladatok

A jogi oldalak (`/terms`, `/privacy`, `/dpa`) és a forrásuk (`resources/legal/hu/*.md`, `config/legal.php`) elkészültek. Az alábbi pontok a tulajdonos feladatai, amíg nincsenek kész, a dokumentumok „tervezet” állapotban jelennek meg (`config/legal.php` → `reviewed: false`).

## Kötelező a hatálybalépés előtt

1. **Szolgáltató adatai** a `config/legal.php` `variables` szakaszában:
   - `provider.legal_name` – a szolgáltató teljes neve (cég vagy egyéni vállalkozó),
   - `provider.address` – székhely,
   - `provider.tax_number` – adószám,
   - `provider.registration` – nyilvántartási szám,
   - `provider.phone` – telefonszám,
   - `provider.email` – jelenleg `contact@zsoltacsai.com`, ha lesz `@vendolum.com` cím, cserélni kell.
2. **Adatfeldolgozók** (az Adatkezelési tájékoztató 6.2. és az Adatfeldolgozói szerződés 8.2. pontja):
   - `email.provider` – e-mail-kézbesítő,
   - `payment.provider` – fizetési szolgáltató,
   - `invoicing.provider` – számlázási szolgáltató,
   - `hosting.provider` / `hosting.location` – ellenőrizni, hogy a valós tárhely szerepel-e (jelenleg Contabo GmbH, Németország).
3. **Ügyvédi ellenőrzés** az ÁSZF, az Adatkezelési tájékoztató és az Adatfeldolgozói szerződés szövegén; utána `config/legal.php` → `'reviewed' => true`, és a „tervezet” sáv eltűnik.
4. ~~A jogi elfogadás verziója~~ – **kész**: a `core_tenancy.legal.terms_version` és `privacy_version` értéke a dokumentumok verziójával egyezik (`2026-11-29`), és egy teszt (`LegalVersionConsistencyTest`) őrzi az egyezést a `config/legal.php` `version` mezőjével. A dokumentum módosításakor mindkettőt együtt kell léptetni.
5. **Angol szöveg**: a `resources/legal/en/` alatt elkészült a három dokumentum tájékoztató fordítása (a magyar a hiteles forrás; a felület „tájékoztató fordítás” és „tervezet” jelzést mutat). Az ügyvédi ellenőrzésnek a magyar és az angol szövegre is ki kell terjednie; az angol szöveg jogi hatálya a magyar változatéval azonos módon, a `reviewed` flag átállításával áll be. A helyőrzők angol változatai a `config/legal.php` `variables_by_locale.en` szakaszában vannak, ezeket a szolgáltató adatainak kitöltésekor együtt kell frissíteni.

## Későbbi, nem blokkoló

- Az ÁSZF és az Adatkezelési tájékoztató hivatkozásainak ellenőrzése a regisztrációs űrlapon (a jogi elfogadás mezői már léteznek).
- Adatfeldolgozói szerződés aláírási folyamata (elektronikus elfogadás a regisztrációnál, a verzió naplózásával).
- A NAIH-adatok (`1055 Budapest, Falk Miksa utca 9-11.`, `ugyfelszolgalat@naih.hu`, `+36 1 391 1400`) évenkénti ellenőrzése.
