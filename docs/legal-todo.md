# Jogi dokumentumok – nyitott feladatok

A jogi oldalak (`/terms`, `/privacy`, `/dpa`) és a forrásuk (`resources/legal/hu/*.md`, `config/legal.php`) elkészültek. A 7a. szakasz (adatvédelmi alapok) szeletterve és a jóváhagyásra váró szövegek listája: [`data-protection.md`](data-protection.md). Az alábbi pontok a tulajdonos feladatai, amíg nincsenek kész, a dokumentumok „tervezet” állapotban jelennek meg (`config/legal.php` → `reviewed: false`). Az ügyvédnek továbbítható, egy oldalas kérdéslista: [`legal-review-questions.md`](legal-review-questions.md).

## Kötelező a hatálybalépés előtt

0. **Adatfeldolgozói szerződés (S9):** a `variables` szakasz `provider.*`, `email.provider`, `payment.provider`, `invoicing.provider` értékei az 1. és 3. mellékletbe és a 8. pontba kerülnek; a hu és en szöveg, valamint az EU/UK/US melléklet jogi felülvizsgálata után a `legal.reviewed` kapcsolja ki a „tervezet” jelzést. A DPA verzióját (`legal.documents.dpa.version`) a jóváhagyott szöveg után kell emelni, hogy minden bérlő újra elfogadja. Az elfogadási folyamat (regisztrációnál és a beállításokban, verzióval, lenyomattal és időbélyeggel) az S9-ben elkészült, ezért külön teendő nincs.
   A letöltött példány és a nyilvános szöveg `legal.reviewed = false` esetén tervezetként jelenik meg (a „Hatályos” fejléc helyett „Tervezet kelte”).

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
   - `hosting.provider` / `hosting.location` – a `hosting.provider` Hostman LTD (Ciprus, HE446237; D11), a `hosting.location` `Németország`; a `payment.provider` `Stripe` (D9). A Hostman DPA-ja beszerzendő.
3. **Ügyvédi ellenőrzés** az ÁSZF, az Adatkezelési tájékoztató és az Adatfeldolgozói szerződés szövegén; utána `config/legal.php` → `'reviewed' => true`, és a „tervezet” sáv eltűnik.
4. ~~A jogi elfogadás verziója~~ – **kész**: a `core_tenancy.legal.terms_version` és `privacy_version` értéke a dokumentumok verziójával egyezik (`2026-11-29`), és egy teszt (`LegalVersionConsistencyTest`) őrzi az egyezést a `config/legal.php` `version` mezőjével. A dokumentum módosításakor mindkettőt együtt kell léptetni.
5. **Angol szöveg**: az adatkezelési tájékoztatónak (S10) és a DPA-nak (S9) van angol szövege, ezek jogi felülvizsgálata a 3. pont része; az ÁSZF angol felületen még a magyar szöveget mutatja, „tájékoztató fordítás” jelzéssel (fordítás vagy annak eldöntése, hogy marad így).
6. **Bérlői sablonok (S10)**: a vásárlói adatkezelési tájékoztató, a 30. cikk szerinti nyilvántartás és a válaszlevél-sablonok (`resources/legal/{hu,en}/templates/`, a jogrendszer-függő bekezdések a `modules/Core/lang/{en,hu}/templates.php` fájlban) jogi felülvizsgálata a 3. pont része; a `config/legal.php` `documents.{customer_privacy_notice,processing_record,request_responses}.version` értékét a jóváhagyott szöveg után kell emelni.

## Későbbi, nem blokkoló

- Az ÁSZF és az Adatkezelési tájékoztató hivatkozásainak ellenőrzése a regisztrációs űrlapon (a jogi elfogadás mezői már léteznek).
- A NAIH-adatok (`1055 Budapest, Falk Miksa utca 9-11.`, `ugyfelszolgalat@naih.hu`, `+36 1 391 1400`) évenkénti ellenőrzése.
