# InvoicingSzamlazz – változásnapló

## 2.0.0 (fejlesztés alatt)

- Számlázz.hu Agent provider-regisztráció, multipart XML kliens, XML/PDF lekérdezési alap és válaszhiba maszkolás.
- A kötelező DTO-adatok hiánya miatt issue/MODIFY/STORNO fail-closed; Core szerződésbővítés szükséges a jogszerű kiállítás előtt.
- Az egyeztetés a provider XML-válaszát és az operation key-t használja; az ismeretlen eredmény uncertain marad. A kapcsolatellenőrzés HTTP-kérést végez, a blokkolt issue műveletet a modul nem hirdeti támogatottnak.
