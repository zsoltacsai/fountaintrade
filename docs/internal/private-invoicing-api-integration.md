# Privát számlázó-API: belső integrációs útmutató

Belső, nem publikus dokumentum. Nem kerül a `public/` mappába, a fordításokba, a marketing oldalra vagy nyilvános tárba. Az API létezését a rendes felhasználó nem láthatja. A terv: [`docs/private-invoicing-api-design.md`](../private-invoicing-api-design.md); a modul leírása: [`docs/modules/Invoicing/details.md`](../modules/Invoicing/details.md).

- Útmutató-verzió: **1.1.0** (API: `v1`). Változásnapló: a 15. pontban.
- Az útmutató önálló: más tár ügynöke is egyedül ebből tud csatlakozni. A projekt-skill ([`ft-private-invoicing-api`](../../.ai/skills/ft-private-invoicing-api/SKILL.md)) csak a kemény szabályokat ismétli, a referencia itt van.

## 1. Mi ez és mire való

Gép-gép JSON API, amellyel a platform saját szolgáltatásai (WooCommerce-bolt bővítménye, WP CareGrid, később más saját szolgáltatás) **számlát készítenek egy bérlő nevében**: először tervezetet, majd (csak éles módban) kiállítást. A számlakiállítás ugyanazokon a kapukon megy át, mint a webes felületen (szolgáltató beállítva, eladói profil, ÁFA-ellenőrzés, a szolgáltató napi dátumkapuja): az API ezeket nem kerüli meg.

Nem célja: nyilvános API (az külön, bérlői, csomaghoz kötött funkció), önkiszolgáló hozzáférés, módosító vagy sztornó számla, böngészős hívás, kimenő webhook.

Rejtettség: az API nincs a felhasználói felületen, a súgóban, a fordításokban és a marketingben. Minden jogosulatlan hívás ugyanazt a 404-et kapja, mint egy nem létező útvonal, ezért **a 404 nem jelent „rossz útvonalat”**, lásd a 14. pontot.

Két üzemmód van (a hozzáférésen, nem a tokenen):

| Mód | Mit tud |
|---|---|
| `sandbox` (alapértelmezett) | tervezetet készít és olvas; a kiállítás mindig `409 sandbox_mode`, a szolgáltató felé nem megy hívás. Teszthez ez az egyetlen megengedett mód. |
| `live` | a kiállítást is elvégzi, ha a hozzáférés plafonja és a token `invoices:issue` jogosultságot ad. Csak a platform admin kapcsolhatja külön megerősítéssel. |

A mód a hozzáférés létrehozásakor dől el és nem módosítható; váltáshoz az admin visszavonja a hozzáférést és újat ad.

## 2. Hozzáférés kérése

A hozzáférés **nem önkiszolgáló**. Csak a platform admin (`/admin/integrations`, 2FA-val) adhat:

1. a szolgáltatásfiókot (dedikált, megerősített e-mail című felhasználó, a bérlőben **Vezető** szerepkörrel; ne személyes fiók legyen);
2. a bérlőt, a jogosultság-plafont (`invoices:create`, `invoices:issue`, `invoices:read`), a módot (`sandbox` vagy `live`), a lejáratot (legfeljebb 365 nap) és a napi kiállítási korlátot (alap 200);
3. a tokent: név, kliensazonosító (`client_key`, kisbetű, szám, kötőjel; a külső azonosítók névtere), jogosultságok a plafonon belül, IP-engedélylista (éles tokenhez erősen ajánlott), lejárat (alap 90 nap, legfeljebb 365; legfeljebb 3 egyidejűleg aktív token hozzáférésenként).

A kérésben meg kell adni: a kliens nevét, a javasolt `client_key`-t, a futtató szerver kimenő IP-címeit, a szükséges jogosultságokat, a módot és az indoklást. A felelős és a kapcsolattartó: a tulajdonos (16. pont).

## 3. Token átvétele és tárolása (titokkezelés ügynöknek)

- A nyers token **egyszer** látszik, az admin felületen a létrehozáskor. A **tulajdonos** helyezi el a céltár titokkezelőjében vagy a futtatási környezet változójában.
- **Ügynök soha nem kér, nem lát, nem másol tokent** beszélgetésbe, promptba, parancssorba, repóba, naplóba, tesztkimenetbe, PR-leírásba vagy dokumentumba. A `.env` és a titokfájlok tartalmát nem olvassa ki. Ha a feladathoz token kell, a tulajdonost kéri meg, hogy állítsa be a futtatási környezetben.
- A kódban csak a környezeti változó **neve** szerepel, a `config()`-on át (a név tartalmazza a `TOKEN` szót, hogy a naplóredakció takarja).
- Forma: `vdl_<12 karakter kulcsazonosító>.<43 karakter titok>`. Az útmutatóban csak nyilvánvalóan hamis példa szerepel: `vdl_EXAMPLEKEY00.EXAMPLE_NOT_A_REAL_SECRET`.
- Kiszivárgott token: azonnali visszavonás az admin felületen (vagy `php artisan ft:private-api:revoke <hozzáférés-azonosító>`), új token; a tulajdonos értesítése.
- Forgatás: az admin új tokent ad, a régi legfeljebb 7 napig marad érvényes az átállásra. A lejáratot naptárba kell venni; a lejárt token 404.

## 4. Alap URL-ek környezetenként

Az alap URL a **gazdagépet és az útvonal-prefixet együtt** egyetlen környezeti változóban adja (pl. `INVOICING_API_BASE_URL`); a prefix a céltárban nem lehet beégetve, mert a céltár lehet nyilvános.

| Környezet | Alap URL |
|---|---|
| helyi (Docker) | a helyi stack alkalmazás-portja + `/api/private/v1` |
| staging | a terv 26. pontja szerint később, külön VPS-en |
| éles | a Vendolum domainen + `/api/private/v1`; a pontos gazdagépet a tulajdonos adja |

Az API-t a `invoicing.private-api` platform flag kapcsolja; kikapcsolva minden hívás 404 (vészleállítás).

## 5. Hitelesítés és jogosultságok

- Minden kérés: `Authorization: Bearer <token>` és `Accept: application/json`. Sütit, munkamenetet, CSRF-et és CORS-t az API nem használ; böngészőből nem hívható.
- A tényleges jogosultság a token jogosultsága, a hozzáférés plafonja és a szolgáltatásfiók **aktuális** bérlői jogosultsága metszete, minden híváskor újraszámolva. Ha a fiók szerepét csökkentik, kiveszik a bérlőből, vagy a bérlő felfüggesztett lesz, a token azonnal 404-et kap.

| Jogosultság | Mit enged | Szükséges bérlői jogosultság |
|---|---|---|
| `invoices:create` | tervezet létrehozása | `invoicing.invoices.manage` |
| `invoices:issue` | kiállítás (`issue: true` vagy az `issue` végpont); csak `live` módban | `invoicing.invoices.manage` |
| `invoices:read` | állapot, keresés külső hivatkozásra, PDF | `invoicing.invoices.view` |

Új token alapból csak `invoices:create` és `invoices:read` jogosultságot kap.

**Induló ellenőrzés:** a futás elején `GET /self`. A válasz: `key_id`, `client_key`, `scopes`, `expires_at`, `currency`, `mode` (`sandbox` vagy `live`), `can_issue`. Tesztet csak akkor szabad futtatni, ha `mode = sandbox`.

## 6. Végpont-referencia

Alap: `/api/private/v1`. Minden sikeres válasz `{"data": …}`. Minden hitelesített válasz tartalmaz `X-Request-Id` (ULID) és `Cache-Control: no-store` fejlécet. A számla-erőforrás: `id`, `status` (`draft`, `issued`, `uncertain`), `invoice_number`, `invoice_type`, `external_reference`, `currency`, `net_total`, `vat_total`, `gross_total` (egész másodlagos pénzegység), `issued_at`, `has_pdf`. Eladói pillanatkép, szolgáltató-azonosító és hitelesítő adat sosem része.

### `GET /self`

Lásd az 5. pontot. Példa: `{"data": {"key_id": "EXAMPLEKEY00", "client_key": "shop-1", "scopes": ["invoices:create", "invoices:read"], "expires_at": "2027-01-01T00:00:00+00:00", "currency": "HUF", "mode": "sandbox", "can_issue": false}}`.

### `POST /invoices` (`invoices:create`; `issue: true` esetén `invoices:issue` is)

Kötelező fejléc: `Idempotency-Key` (`^[A-Za-z0-9._:-]{16,128}$`). Törzs (JSON objektum, legfeljebb 262144 bájt, **ismeretlen mezőre 422**):

| Mező | Kötelező | Megjegyzés |
|---|---|---|
| `external_reference` | igen | 1–80 karakter, `^[A-Za-z0-9._:-]+$`; a `client_key` névterében egyedi |
| `currency` | igen | egyeznie kell a bérlő pénznemével (`GET /self`) |
| `expected_totals` | javasolt | `{"net": 2000, "vat": 540, "gross": 2540}` egész másodlagos egységben; eltérésnél `422 totals_mismatch`, nem készül számla |
| `buyer_name`, `buyer_country_code` | igen | a kód kétbetűs (ISO 3166-1 alpha-2) |
| `buyer_tax_number`, `buyer_postal_code`, `buyer_city`, `buyer_address_line`, `buyer_street`, `buyer_house_number` | nem | |
| `fulfillment_date`, `due_date` | nem | `YYYY-MM-DD` |
| `payment_method` | nem | `transfer`, `cash`, `card` |
| `language_code` | nem | `hu`, `en` |
| `note` | nem | legfeljebb 500 karakter |
| `lines[]` | igen, 1–50 | `description`, `quantity` (legfeljebb 3 tizedes), `unit_price` (nettó, legfeljebb 2 tizedes), `vat_rate_bp` (0–10000), `unit`, `vat_rate_code` |
| `issue` | nem | `true`: a tervezet után azonnal kiállítás |

Nincs a bemenetben (és 422-t ad): `invoice_date` (a számla dátumát a szerver adja, a bérlő időzónájában), `tenant_id`, felhasználó- és szolgáltatóazonosító, eladói adat. A 0%-os, mentes vagy fordított adózású soron a `vat_rate_code` kötelező (`422 vat_code_required`).

Példa kérés: `{"external_reference": "order-1001", "currency": "HUF", "buyer_name": "Example Customer Kft.", "buyer_country_code": "HU", "buyer_postal_code": "1051", "buyer_city": "Budapest", "buyer_address_line": "Example utca 1.", "lines": [{"description": "Consulting", "quantity": "2", "unit_price": "1000", "vat_rate_bp": 2700}]}`.

Státuszok: `201` új tervezet; `200` ismétlés vagy sikeres kiállítás; `202` a kiállítás bizonytalan (`uncertain`, lásd a 8. pontot); `400`, `403`, `409`, `413`, `422`, `429` a 7. pont szerint.

### `GET /invoices?external_reference=…` és `GET /invoices/{id}` (`invoices:read`)

Csak a **ugyanazzal a `client_key`-jel létrehozott** számla látható; minden más `404 invoice_not_found`. A lekérdezés a bizonytalan állapot egyeztetésére és az ismétlések ellenőrzésére való.

### `GET /invoices/{id}/pdf` (`invoices:read`)

A kiállított számla archivált PDF-je (`application/pdf`, `Content-Disposition: attachment`). Ha a számla tervezet vagy a PDF még nincs archiválva: `404 pdf_not_available`; később újra lehet próbálni. A PDF nem publikus URL, csak ezen a végponton át érhető el.

### `POST /invoices/{id}/issue` (`invoices:issue`)

Meglévő tervezet kiállítása; kötelező `Idempotency-Key`; törzs nem kell. `sandbox` módban `409 sandbox_mode`. A kapuk (szolgáltató, eladói profil, dátumkapu, napi korlát) zárása esetén `409 issuing_unavailable`, a tervezet megmarad.

## 7. Hibamodell és kódok

Forma: `{"error": {"code": "snake_case", "message": "English text", "details": {…}, "request_id": "…"}}`. Az üzenet rövid és angol; a `details` csak mezőhibánál (mező → ok) és konfliktusnál (`invoice_id`) van. A jogosulatlan esetek keretrendszer-szintű 404-ét nem JSON hibatörzs követi.

| Státusz | `code` | Mit jelent | Teendő |
|---|---|---|---|
| 400 | `idempotency_key_required` | hiányzó vagy rossz formájú `Idempotency-Key` | javítani, nem újrapróbálható |
| 400 | `malformed_request` | a törzs nem JSON objektum | javítani |
| 403 | `insufficient_scope` | érvényes token, de a műveletre nincs jogosultsága | emberi beavatkozás (új token) |
| 404 | `invoice_not_found` | nincs ilyen számla a kliens névterében | nem újrapróbálható |
| 404 | `pdf_not_available` | a PDF még nincs archiválva, vagy tervezet | később újrapróbálható |
| 404 | `not_found` | érvényes tokennel ismeretlen útvonal | az útvonalat javítani |
| 409 | `idempotency_conflict` | a kulcs már másik törzzsel szerepelt | **új kulcs csak új kéréshez**; az ismétlés azonos törzset küldjön |
| 409 | `external_reference_conflict` | a hivatkozás már másik tartalommal szerepelt | `GET`-tel egyeztetni, emberi döntés |
| 409 | `request_in_progress` | az azonos kérés még fut | `Retry-After` után ugyanazzal a kulccsal újra |
| 409 | `issuing_unavailable` | a kiállítás kapuja zár (nincs szolgáltató, nem kész a beállítás, dátumkapu); a tervezet megmarad | emberi beavatkozás, később ugyanazon számlán az `issue` végpont |
| 409 | `sandbox_mode` | a hozzáférés `sandbox` módú, kiállítani nem lehet | a teszt ezt várja; élesítés a tulajdonos döntése |
| 413 | `payload_too_large` | a törzs > 262144 bájt | csökkenteni |
| 422 | `validation_failed` | mezőhiba (`details`: mező → ok) | javítani |
| 422 | `currency_unsupported` | a pénznem nem a bérlőé | javítani |
| 422 | `totals_mismatch` | a szerver által számolt összeg eltér az `expected_totals`-tól; a `details` a számolt értéket adja | a sorok vagy a kerekítés javítása |
| 422 | `vat_code_required` | 0%-os sorhoz nincs `vat_rate_code` | javítani |
| 429 | `rate_limited` | korlát túllépve (csak érvényes tokennek) | `Retry-After` után |
| 500 | `server_error` | általános hiba | ugyanazzal a kulccsal, exponenciális visszalépéssel újrapróbálható; a `request_id`-t a tulajdonosnak megadni |

## 8. Idempotencia használata

- Minden `POST` kér `Idempotency-Key` fejlécet. Azonos kulcs + azonos törzs → az eredeti válasz, `Idempotent-Replayed: true` fejléccel, új számla nélkül. Azonos kulcs + eltérő törzs → `409 idempotency_conflict`.
- Az `external_reference` üzleti kulcs is: ugyanaz a rendelés új kulccsal sem készít második számlát (azonos tartalommal `200` a meglévővel, eltérővel `409 external_reference_conflict`).
- Képzés: WooCommerce: `external_reference` = a bolt azonosítója + rendelés azonosítója (pl. `woo-shop1:1001`). Stripe: a **számla** azonosítója (`in_…`, nem az esemény `evt_…`) + a cél (`wpcg:stripe-invoice:in_…:subscription_invoice`). A kulcs ugyanebből képezhető.
- **Bizonytalan állapot (`202`, `status: uncertain`): tilos új kulccsal vagy újra elküldeni.** A szolgáltatónál lehet már számla. Teendő: `GET /invoices?external_reference=…` időnként, amíg a státusz `issued` nem lesz, vagy emberi egyeztetés.
- Az idempotencia-sorok a számla élettartamáig élnek.

## 9. Újrapróbálás és időkorlátok

- Ajánlott `timeout` 10–20 mp, `connectTimeout` legfeljebb 5 mp, átirányítás **nem követve**.
- Újrapróbálás csak hálózati hibára, `429`-re és `5xx`-re, **ugyanazzal a kulccsal és törzzsel**, exponenciális visszalépéssel (pl. 30 mp, 2 perc, 10 perc), a `Retry-After` tiszteletben tartásával. 4xx-re soha.
- Laravel kliensnél a hívás sorfeladatból fusson (`$tries`, `backoff`), ne a fizetési webhook tranzakciójában.

## 10. Korlátok

Tokenenként percenként 60 hívás, `POST`-ra 20; kiállításra percenként 20 (bérlőnként és tokenenként); hozzáférésenként napi kiállítási plafon (alap 200). `429` csak érvényes tokennek jár. Az érvénytelen tokenes kérések IP-nként percenként 30-ig számolódnak, de továbbra is 404-et kapnak.

## 11. Tesztelés

- **Éles számla kiállítása tesztből tilos.** Teszt csak `sandbox` módú hozzáféréssel fut; az indulásnál a `GET /self` `mode` mezőjét ellenőrizni kell, és ha nem `sandbox`, a teszt leáll.
- A saját tesztek külső hívása `Http::fake()` mögött fut (`Http::preventStrayRequests()`), a tesztadatok kitalált (példa vevő, `example.test` cím, kitalált azonosítók).
- A próbabérlő és a hozzá tartozó `sandbox` hozzáférés kérése a tulajdonostól. A próbabérlőn létrejött tervezeteket nem az ügynök törli: jelezni kell a tulajdonosnak.
- Az API saját tesztjei (`modules/Invoicing/tests/PrivateApi`) a kapuk viselkedését bizonyítják; a szolgáltatói kiállítás tesztfiókos igazolása külön, naplózott lépés.

## 12. Példa-integrációk vázlata

**(a) WooCommerce-bővítmény.** A rendelés oldalán „Számla készítése” gomb; a bővítmény **szerveroldalról** (PHP `wp_remote_post`) hívja az API-t, a token a bővítmény beállításában van, nem a böngészőben. Leképezés (a WooCommerce mezők pontos, aktuális alakját a megvalósítás előtt igazolni kell): `external_reference` ← bolt + rendelés `id`; `buyer_name` ← `billing.company`, ennek híján `first_name` + `last_name`; `buyer_postal_code`, `buyer_city`, `buyer_country_code` ← `billing.postcode`, `billing.city`, `billing.country`; `buyer_address_line` ← `billing.address_1` + `address_2`; `lines[]` ← `line_items`, a szállítás és a díj külön sor, `quantity = 1`; `payment_method` ← a fizetési mód azonosítóból táblázattal; `note` ← `Order #<szám>`. A sor-nettó összeget az `unit_price × quantity` kerekítése eltérítheti, ezért mindig küldjünk `expected_totals`-t.

**(b) Laravel / WP CareGrid.** Új `InvoiceSubmissionProvider`-megvalósítás: `Http::withToken(config('services.invoicing.token'))->baseUrl(config('services.invoicing.base_url'))->timeout(15)->connectTimeout(5)->withOptions(['allow_redirects' => false])->withHeaders(['Idempotency-Key' => $key])->post('invoices', $payload)`. Eredmény-leképezés: `201`/`200` + `issued` → siker számlaszámmal; `202` → egyeztetést igénylő állapot (`GET` külső hivatkozásra); `409 issuing_unavailable` vagy `sandbox_mode` → a „kiállítás letiltva” állapot. A hívás sorfeladatból fusson. A kliens kódjában nincs `/api/private` előtag: az alap URL és a prefix közös környezeti változóból jön.

## 13. Biztonsági ellenőrzőlista az integrálónak

- A token csak szerveroldalon, nem böngészőből és nem mobilkliensből; TLS-ellenőrzés bekapcsolva; átirányítás követése kikapcsolva.
- A token, a törzs és a vevői személyes adat nem kerül naplóba; a hibaüzenet nem megy a végfelhasználóhoz (csak a `request_id`).
- Ha a céltár nyilvános: nincs benne az útmutató, token, alap URL, prefix; a tesztekben kitalált értékek szerepelnek; titokellenőrzés (secret scanning) be van kapcsolva.
- IP-engedélylista beállítva; lejárat és forgatás naptárba véve; legkisebb jogosultság (ne kapjon `invoices:issue`-t, aki nem állít ki).
- A `request_id`-t hiba esetén a tulajdonosnak kell átadni, aki az admin hívásnaplójában megnézi (törzs nincs benne).

## 14. Hibakeresés

**Minden hívás 404.** Ez szándékos: a rendszer nem árulja el, melyik feltétel hiányzik. Ellenőrizendő sorrendben: (1) a `Authorization: Bearer` fejléc és a token formája; (2) a token lejárt vagy vissza lett vonva; (3) a hívó IP-je nincs az engedélylistán; (4) a hozzáférés lejárt, vissza lett vonva; (5) a szolgáltatásfiók megszűnt tagja a bérlőnek, nincs megerősített e-mailje, vagy a szerepköre elvesztette a jogosultságot; (6) a bérlő felfüggesztett; (7) a platform flag ki van kapcsolva (vészleállítás); (8) a bázis URL vagy a prefix hibás. Az 1–7. pontot csak az admin látja a hívásnaplóban és a hozzáférés részletein.

- `403 insufficient_scope`: új token a megfelelő jogosultsággal.
- `409`: a 7. pont táblája szerint; `issuing_unavailable` esetén a tervezet megvan, a kiállítás emberi beavatkozás után az `issue` végponton ismételhető.
- `422`: a `details` mezőnként mondja meg az okot.
- `202` / `uncertain`: a 8. pont szerint egyeztetni, nem újraküldeni.
- `429`: a `Retry-After` után.

## 15. Verziózás és változásnapló

Az API verziója az útvonalban van (`v1`). Szabály: mezőt hozzáadni szabad, törölni vagy jelentését változtatni nem; új hibakód csak bővítés; törés új főverziót kap, az elavult verzió legalább egy kiadásig fut. Az API viselkedését módosító minden PR frissíti ezt az útmutatót, a verzióját és a változásnaplót; az egyezés-teszt (`PrivateApiGuideTest`) a végpontokat, a jogosultságokat, a hibakódokat és a módokat veti össze a kóddal.

| Dátum | Útmutató | Változás | Kit érint |
|---|---|---|---|
| 2026-12-07 | 1.1.0 | `GET /invoices/{id}/pdf`; `sandbox` és `live` mód (`mode` a `GET /self` válaszában, `409 sandbox_mode`); `ft:private-api:list` és `ft:private-api:revoke`; a teljes útmutató és a gépi blokk | minden integráló |
| 2026-12-05 | 1.0.0 | első szelet: `GET /self`, `POST/GET /invoices`, `GET /invoices/{id}`, `POST /invoices/{id}/issue` | minden integráló |

## 16. Kapcsolattartó és felelős

Az API felelőse az Invoicing ügynök (a szerződéseknél az Architekt). A hozzáférés kérésének és a vészleállításnak a felelőse a tulajdonos; a szolgáltatói kapcsolattartó e-mail a gyökér `AGENTS.md`-ben dokumentált cím. Az integrálóknak szánt csatorna a tulajdonossal egyeztetendő; az útmutató nyilvános tárba nem másolható.

## Gépi blokk

Az egyezés-teszt ezt a blokkot olvassa; a formátum rögzített. Végpont-sor: `METHOD /útvonal jogosultság` (`-`: bármely érvényes token).

```machine
version: v1
GET /self -
POST /invoices invoices:create
GET /invoices invoices:read
GET /invoices/{id} invoices:read
GET /invoices/{id}/pdf invoices:read
POST /invoices/{id}/issue invoices:issue
scopes: invoices:create invoices:issue invoices:read
modes: sandbox live
errors: currency_unsupported external_reference_conflict idempotency_conflict idempotency_key_required insufficient_scope invoice_not_found issuing_unavailable malformed_request not_found payload_too_large pdf_not_available rate_limited request_in_progress sandbox_mode server_error totals_mismatch validation_failed vat_code_required
```
