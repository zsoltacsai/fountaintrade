---
name: ft-private-invoicing-api
description: "FountainTrade: a rejtett (privát) számlázó-API hívása vagy módosítása (Invoicing modul, /api/private/v1, tokenes gép-gép belépő saját szolgáltatásoknak, pl. WooCommerce-bővítmény, WP CareGrid). Kemény szabályok: ügynök sosem kér és nem lát tokent, éles számla tesztből tilos (sandbox mód), a rejtettség (egységes 404, nincs utalás felületen, fordításban, frontendben), az útmutató és az egyezés-teszt karbantartása. Használd az API-t hívó kliens írásakor és az API módosításakor; a referencia az útmutatóban van."
---

# Privát számlázó-API

A teljes referencia (végpontok, hibakódok, idempotencia, hibakeresés) egyetlen helyen van: [`docs/internal/private-invoicing-api-integration.md`](../../../docs/internal/private-invoicing-api-integration.md). **Ezt a skillt ne bővítsd referenciával, csak a szabályokkal**, különben elavul. Terv: `docs/private-invoicing-api-design.md`; modul: `docs/modules/Invoicing/details.md`.

## Kemény szabályok (kliens írásakor)

1. **Token:** ügynök soha nem kér, nem olvas és nem ír ki tokent (beszélgetés, prompt, parancssor, repó, napló, tesztkimenet, PR, dokumentum). A `.env` és a titokfájlok tartalmát nem olvasd. Ha token kell, a tulajdonost kéred, hogy a futtatási környezetben állítsa be; a kódban csak a változó neve szerepel, `config()`-on át.
2. **Éles számla tesztből tilos.** Teszt csak `sandbox` módú hozzáféréssel fut: a teszt indulásán `GET /self` `mode = sandbox`, különben leáll. A saját tesztek külső hívása `Http::fake()` mögött fut, kitalált adatokkal.
3. **Az alap URL-t és a prefixet** (`/api/private/…`) a céltárban nem égeted be: egyetlen környezeti változó adja. Nyilvános céltárba nem kerül az útmutató, token, alap URL.
4. **Idempotencia:** minden `POST` kap `Idempotency-Key`-t és `external_reference`-t; bizonytalan (`202`/`uncertain`) állapotban **nem küldesz újra**, hanem `GET`-tel egyeztetsz. Újrapróbálás csak hálózati hibára és 5xx-re, ugyanazzal a kulccsal.
5. A token csak szerveroldalon él; a token, a törzs és a vevői adat nem kerül naplóba.

## Az API módosításakor

- **Rejtettség:** minden jogosulatlan hívás ugyanaz a 404; nincs `Set-Cookie`, CORS, 405 vagy 429 hitelesítés nélkül. Az API nincs a felhasználói felületen, a súgóban, a `lang` fájlokban, az Inertia propokban, a frontend forrásaiban és a buildben (`PrivateApiHygieneTest`, `scripts/check-private-api-concealment.sh`). Hibaüzenet nem kap fordítókulcsot.
- **Útmutató:** az útmutató (és verziója, változásnaplója, gépi blokkja) ugyanabban a PR-ben frissül; a `PrivateApiGuideTest` a végpontokat, jogosultságokat, hibakódokat és módokat összeveti a kóddal. Új hibakód vagy végpont dokumentálás nélkül nem megy át a CI-n.
- **Kapuk:** a kiállítás a meglévő `IssueInvoice` útján megy; új kiállító út, kapcsoló vagy dátum-felülírás nem keletkezik. A throttle-értékek és a meglévő limiterek változatlanok.
- **Bérlői elkülönítés:** a bérlő kizárólag a hozzáférésből jön; minden lekérdezés bérlő- és `client_key`-szűrt; új végponthoz kötelező izolációs teszt (`ft-tenancy`).
- **Szerződés:** a `Contracts\PrivateApi` változása Architekt-hatáskör; a PR-ben „Szerződésváltozás” szakasz.
