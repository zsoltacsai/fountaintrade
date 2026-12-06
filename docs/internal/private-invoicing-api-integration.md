# Privát számlázó-API: belső integrációs útmutató

Belső, nem publikus dokumentum. Nem kerül a `public/` mappába, a fordításokba vagy a marketing oldalra. A végpont nincs a nyilvános dokumentációban, és a `vendolum.com` felületén sem szerepel. A terv: [`docs/private-invoicing-api-design.md`](../private-invoicing-api-design.md).

Állapot: **első szelet** (hozzáférés, token, a legszűkebb számlakiállító végpontok, admin felület). A teljes útmutató (WooCommerce webhook-fogadó, WP CareGrid, bővebb olvasási végpontok) a későbbi szeletekben készül.

## 1. Mi ez

Egy rejtett, gép-gép közötti JSON API, amelyen a platform saját szolgáltatásai (WooCommerce-bolt, WP CareGrid) számlát készítenek egy bérlő nevében. Csak a platform ADMIN adhat hozzá hozzáférést, felhasználónként és bérlőnként. A számlakiállítási kapuk (NAV-technikai felhasználó, szolgáltató-beállítás, ÁFA-kód, bérlő-állapot) ugyanazok, mint a felületen.

A funkciót a `invoicing.private-api` rejtett feature flag kapcsolja (platform-hatókör, alapból ki). Kikapcsolva minden hívás 404-et kap.

## 2. Hozzáférés kiadása (admin)

1. Az `/admin/integrations` oldalon (csak platform admin, 2FA-val; mindenki másnak 404) keresd meg a felhasználót e-mail-cím alapján.
2. A jelölt bérlői tagsági sora csak akkor választható, ha a felhasználó e-mail-címe megerősített, a bérlő aktív, a felhasználó aktív tag, és a szerepköre birtokolja a kért jogosultságokat (`invoices:create` és `invoices:issue` → `invoicing.invoices.manage`, `invoices:read` → `invoicing.invoices.view`).
3. A hozzáférés jelszavas megerősítéssel, indoklással és lejárattal (legfeljebb 365 nap) jön létre. Egy felhasználó–bérlő párra egy aktív hozzáférés lehet.
4. A hozzáférés alatt tokenek hozhatók létre (legfeljebb 3 aktív): név, kliensazonosító (`client_key`, kisbetű, szám, kötőjel), jogosultságok a plafonon belül, opcionális IP-engedélylista, lejárat (nem lehet a hozzáférésénél későbbi; a felület a hozzáférés lejáratára vágja).
5. A nyers token **csak a létrehozás válaszában** látható. Elvesztése esetén forgatni vagy újat kiadni kell.

Forgatás: az új token azonnal él, a régi legfeljebb 7 napig marad érvényes (az átállásra), vagy előbb visszavonható. A hozzáférés visszavonása minden tokenjét azonnal megszünteti. A hozzáférés érvényességét minden híváskor újra ellenőrizzük (aktív tag, aktív bérlő, megerősített e-mail, a szerepkör jogosultságai): ha bármelyik elvész, a token 404-et kap.

## 3. Token és hitelesítés

- Forma: `vdl_<12 hex kulcsazonosító>.<43 karakter titok>`; a titok 256 bites. Csak a titok SHA-256 lenyomata van tárolva.
- Minden kérés: `Authorization: Bearer <token>` és `Accept: application/json`.
- Sütit, munkamenetet, CSRF-et és CORS-t a végpont nem használ; böngészőből nem hívható.
- **Minden hiba egységes 404** (érvénytelen, lejárt, visszavont token, tiltott IP, kikapcsolt flag, elvesztett jogosultság, ismeretlen útvonal, rossz metódus token nélkül): a kliens nem tudja megkülönböztetni a „nincs ilyen végpont” és a „nincs jogosultság” esetet. 429 csak érvényes tokenre jön.

## 4. Végpontok (alapútvonal: `/api/private/v1`)

Minden sikeres válasz: `{"data": ...}`. Minden hitelesített válasz tartalmaz `X-Request-Id` és `Cache-Control: no-store` fejlécet.

| Metódus és útvonal | Jogosultság | Leírás |
|---|---|---|
| `GET /self` | bármely token | a token és a hozzáférés adatai (bérlő, jogosultságok, lejárat, pénznem, kiállítható-e) |
| `POST /invoices` | `invoices:create` (`issue: true` esetén `invoices:issue` is) | számlatervezet létrehozása; kötelező `Idempotency-Key` fejléc |
| `GET /invoices?external_reference=...` | `invoices:read` | a saját kliens számlájának keresése a külső hivatkozás szerint |
| `GET /invoices/{id}` | `invoices:read` | egy számla állapota |
| `POST /invoices/{id}/issue` | `invoices:issue` | kiállítás; kötelező `Idempotency-Key` fejléc |

### Számla létrehozása

Kötelező mezők: `external_reference`, `currency` (a bérlő pénzneme), `buyer_name`, `buyer_country_code`, `buyer_postal_code`, `buyer_city`, `buyer_address_line`, `lines[]` (`description`, `quantity`, `unit_price`, és `vat_rate_bp` vagy `vat_rate_code`). Ismeretlen mezőt a szerver elutasít. A számla dátumát a szerver állítja a bérlő időzónájában. Az opcionális `expected_totals` (`net`, `vat`, `gross`) eltérésnél a kérés 422-t kap, és nem jön létre semmi. Az opcionális `issue: true` mezővel a tervezet létrehozása után azonnal a kiállítás is lefut (ugyanazokkal a kapukkal és visszatérési értékekkel, mint az `issue` végpont).

### Idempotencia

- Azonos `Idempotency-Key` és azonos törzs → ugyanaz az eredmény (`Idempotent-Replayed: true` fejléc), új számla nem készül. Ha az első kérés még fut: 409 `request_in_progress` és `Retry-After`.
- Azonos kulcs eltérő törzzsel → 409 `idempotency_conflict`.
- Azonos `client_key` és `external_reference` másik kulccsal → 409 `external_reference_conflict`, a meglévő számla azonosítójával.
- Kiállításnál a művelet kulcsa a számlából származik, ezért újrapróbálkozás sem küld másodszor a szolgáltatónak. Bizonytalan szolgáltatói válasz → 202; az állapotot lekérdezéssel kell követni, **újra elküldeni nem szabad**.

### Hibaformátum

`{"error": {"code": "...", "message": "...", "details": {...}}}`. Gyakori kódok: `validation_failed` (422; ismeretlen mezőnél a `details` értéke `unknown_field`), `currency_unsupported` (422), `totals_mismatch` (422), `idempotency_key_required` (400), `malformed_request` (400), `payload_too_large` (413), `insufficient_scope` (403), `invoice_not_found` (404), `idempotency_conflict`, `external_reference_conflict`, `request_in_progress` (409), `issuing_unavailable` (409, a tervezet megmarad), `rate_limited` (429, `Retry-After`).

## 5. Korlátok

Kérésenként legfeljebb 262144 bájt törzs. Tokenenként percenként 60 hívás, írásra 20, kiállításra 20 (bérlőnként is); hozzáférésenként napi kiállítási plafon (alapból 200). Az érvénytelen tokenes kérések IP-nként percenként 30-ig számolódnak, de nem kapnak 429-et.

## 6. Naplózás

- Minden hitelesített hívás bekerül a hívásnaplóba (időpont, token-kulcs, metódus, útvonal-minta, állapot, hibakód, számlaazonosító, IP, kérésazonosító, időtartam); törzset és fejlécet nem tárolunk. Megőrzés: 180 nap (`ft:private-api:prune-calls`, naponta).
- A hozzáférés és a tokenek életciklusa platformszintű auditnaplóba kerül (`invoicing.private_api.*`), titok nélkül; a bérlő saját auditnaplójában nem jelenik meg.

## 7. Következő szeletek (nincs megvalósítva)

- WooCommerce webhook-fogadó HMAC-aláírással és a WordPress-oldali bővítmény;
- WP CareGrid kliens;
- PDF-letöltés és bővebb olvasási végpontok;
- sandbox/éles mód szétválasztása.
