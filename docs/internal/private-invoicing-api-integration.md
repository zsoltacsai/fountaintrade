# Privát számlázó-API: belső integrációs útmutató

Belső, nem publikus dokumentum. Nem kerül a `public/` mappába, a fordításokba, a marketing oldalra vagy nyilvános tárba. Az API létezését a rendes felhasználó nem láthatja. A terv: [`docs/private-invoicing-api-design.md`](../private-invoicing-api-design.md); a modul leírása: [`docs/modules/Invoicing/details.md`](../modules/Invoicing/details.md).

- Útmutató-verzió: **1.3.0** (API: `v1`). Változásnapló: a 15. pontban.
- Az útmutató önálló: más tár ügynöke is egyedül ebből tud csatlakozni. A projekt-skill ([`ft-private-invoicing-api`](../../.ai/skills/ft-private-invoicing-api/SKILL.md)) csak a kemény szabályokat ismétli, a referencia itt van.

## 1. Mi ez és mire való

Gép-gép JSON API, amellyel a platform saját szolgáltatásai (WooCommerce-bolt bővítménye, WP CareGrid, később más saját szolgáltatás) **számlát készítenek egy bérlő nevében**: először tervezetet, majd (csak éles módban) kiállítást. A számlakiállítás ugyanazokon a kapukon megy át, mint a webes felületen (szolgáltató beállítva, eladói profil, ÁFA-ellenőrzés, a szolgáltató napi dátumkapuja): az API ezeket nem kerüli meg.

Nem célja: nyilvános API (az külön, bérlői, csomaghoz kötött funkció), önkiszolgáló hozzáférés, módosító vagy sztornó számla, böngészős hívás, kimenő webhook.

Rejtettség: az API nincs a felhasználói felületen, a súgóban, a fordításokban és a marketingben. Minden jogosulatlan hívás ugyanazt a 404-et kapja, mint egy nem létező útvonal, ezért **a 404 nem jelent „rossz útvonalat”**, lásd a 14. pontot.

Két üzemmód van (a hozzáférésen, nem a tokenen):

| Mód | Mit tud |
|---|---|
| `sandbox` (alapértelmezett) | tervezetet készít és olvas; a kiállítás (`invoices:issue` jogosultsággal) mindig `409 sandbox_mode`, a szolgáltató felé nem megy hívás; a PDF-végpont tervezetre `404 pdf_not_available`. Teszthez ez az egyetlen megengedett mód. |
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

- Minden kérés: `Authorization: Bearer <token>` és `Accept: application/json`; `POST`-nál `Content-Type: application/json` is ajánlott (a szerver a törzset a fejléctől függetlenül JSON-ként értelmezi, tehát hiánya nem hiba). Sütit, munkamenetet, CSRF-et és CORS-t az API nem használ; böngészőből nem hívható.
- A tényleges jogosultság a token jogosultsága, a hozzáférés plafonja és a szolgáltatásfiók **aktuális** bérlői jogosultsága metszete, minden híváskor újraszámolva. Ha a fiók szerepét csökkentik, kiveszik a bérlőből, vagy a bérlő felfüggesztett lesz, a token azonnal 404-et kap.

| Jogosultság | Mit enged | Szükséges bérlői jogosultság |
|---|---|---|
| `invoices:create` | tervezet létrehozása | `invoicing.invoices.manage` |
| `invoices:issue` | kiállítás (`issue: true` vagy az `issue` végpont); csak `live` módban | `invoicing.invoices.manage` |
| `invoices:read` | állapot, keresés külső hivatkozásra, PDF | `invoicing.invoices.view` |

Új token alapból csak `invoices:create` és `invoices:read` jogosultságot kap.

**Az ellenőrzések sorrendje** (az első sikertelen dönt): hitelesítés (hiba: egységes 404) → forgalomkorlát (`429`) → az útvonal jogosultsága (`403 insufficient_scope`) → az `Idempotency-Key` és a törzs formája (`400`, `413`) → az `issue: true` mező jogosultsága (`403 insufficient_scope`) → mezőellenőrzés (`422`) → üzemmód (`409 sandbox_mode`) → kiállítási kapuk (`409 issuing_unavailable`, kiállítási korlát `429`). Következmény: `invoices:issue` nélküli tokennel a kiállítási kísérlet (az `issue` végpont vagy az `issue: true` mező) **sandboxban is `403 insufficient_scope`**, nem `409 sandbox_mode`; a `409 sandbox_mode` csak `invoices:issue` jogosultságú sandbox tokennel látható.

**Induló ellenőrzés:** a futás elején `GET /self`. A válasz: `key_id` (12 kisbetűs hexadecimális karakter, a token `vdl_` utáni első szakasza), `client_key`, `scopes`, `expires_at`, `currency`, `mode` (`sandbox` vagy `live`), `can_issue`. A `can_issue` akkor `true`, ha a token jogosultságai között ott van az `invoices:issue`, **és** a mód `live`, **és** a bérlőnek be van állítva számlakibocsátó szolgáltatója; egyébként `false`. Sandboxban ezért mindig `false`, akkor is, ha a `scopes` tartalmazza az `invoices:issue`-t. Tesztet csak akkor szabad futtatni, ha `mode = sandbox`.

## 6. Végpont-referencia

Alap: `/api/private/v1`. Minden sikeres válasz `{"data": …}`. Minden hitelesített válasz tartalmaz `X-Request-Id` (ULID) és `Cache-Control` fejlécet (`no-store`, a keretrendszer `private` jelzőt is hozzátehet). A számla-erőforrás: `id`, `status` (`draft`, `issued`, `uncertain`), `invoice_number`, `invoice_type`, `external_reference`, `currency`, `net_total`, `vat_total`, `gross_total`, `issued_at`, `has_pdf`. Típusok: `id` egész szám; `status`: `draft`, `issued`, `uncertain`; `invoice_type`: `normal`, `modification`, `storno` (az API-n át létrehozott számla `normal`); `invoice_number`, `issued_at`, `external_reference`: szöveg vagy `null`; `has_pdf`: logikai. **Pénzegység:** az összegek egész számok a pénznem **legkisebb egységében**, az ISO 4217 tizedesjegyei szerint: HUF-nál (0 tizedes) forint, EUR-nál cent. A `unit_price` ezzel szemben a pénznem főegységében, tizedessel megadott szöveg. Eladói pillanatkép, szolgáltató-azonosító és hitelesítő adat sosem része.

### `GET /self`

Lásd az 5. pontot. Példa: `{"data": {"key_id": "examplekey00", "client_key": "shop-1", "scopes": ["invoices:create", "invoices:read"], "expires_at": "2027-01-01T00:00:00+00:00", "currency": "HUF", "mode": "sandbox", "can_issue": false}}`.

### `POST /invoices` (`invoices:create`; `issue: true` esetén `invoices:issue` is)

Kötelező fejléc: `Idempotency-Key` (`^[A-Za-z0-9._:-]{16,128}$`). Törzs (JSON objektum, legfeljebb 262144 bájt, **ismeretlen mezőre 422**):

| Mező | Kötelező | Megjegyzés |
|---|---|---|
| `external_reference` | igen | 1–80 karakter, `^[A-Za-z0-9._:-]+$`; a `client_key` névterében egyedi |
| `currency` | igen | egyeznie kell a bérlő pénznemével (`GET /self`) |
| `expected_totals` | ajánlott (mindig küldd) | `{"net": 2000, "vat": 540, "gross": 2540}` egész számként, a pénznem legkisebb egységében (HUF: forint, EUR: cent; lásd a pénzegységet fent); eltérésnél `422 totals_mismatch`, nem készül számla |
| `buyer_name`, `buyer_country_code` | igen | a kód kétbetűs (ISO 3166-1 alpha-2) |
| `buyer_tax_number`, `buyer_postal_code`, `buyer_city`, `buyer_address_line`, `buyer_street`, `buyer_house_number` | nem | mindegyik nem kötelező és egymástól független; a `buyer_address_line` a cím egy soros szövege, a `buyer_street` és a `buyer_house_number` a bontott változat (nincs kötelező párosítás) |
| `fulfillment_date`, `due_date` | nem | `YYYY-MM-DD` |
| `payment_method` | nem | `transfer`, `cash`, `card` |
| `language_code` | nem | `hu`, `en` |
| `note` | nem | legfeljebb 500 karakter |
| `lines[]` | igen, 1–50 | `description` (szöveg, legfeljebb 255), `quantity` (**szöveg**, legfeljebb 3 tizedes, pl. `"2"` vagy `"1.5"`; egész szám is elfogadott), `unit_price` (**szöveg**, nettó, a főegységben, legfeljebb 2 tizedes), `vat_rate_bp` (egész, 0–10000, a 2700 = 27%), `unit` (szabad szöveg, legfeljebb 32), `vat_rate_code` (kisbetűs azonosító, legfeljebb 32) |
| `issue` | nem | `true`: a tervezet után azonnal kiállítás |

**Kerekítés:** soronként történik, fél felfelé. Az `unit_price` a pénznem tizedesjegyeire kerekül (HUF-nál egész forintra: `"10.5"` → 11, `"1234.50"` → 1235), a sor nettója az így kerekített egységár × mennyiség, szintén a legkisebb egységre kerekítve; az ÁFA soronként számolódik a sor nettójából; a számla összegei a sorok összegei. Az `expected_totals` ezzel az eredménnyel vetődik össze. Számítási példa (HUF, 27%): sor 1: `quantity "3"`, `unit_price "1234.50"` → egységár 1235, nettó 3705, ÁFA 1000 (1000,35 kerekítve); sor 2: `quantity "1.5"`, `unit_price "999"` → nettó 1499 (1498,5 kerekítve), ÁFA 405 (404,73 kerekítve); összesen `{"net": 5204, "vat": 1405, "gross": 6609}`.

Nincs a bemenetben (és 422-t ad): `invoice_date` (a számla dátumát a szerver adja, a bérlő időzónájában), `tenant_id`, felhasználó- és szolgáltatóazonosító, eladói adat. A 0%-os, mentes vagy fordított adózású soron a `vat_rate_code` kötelező (`422 vat_code_required`).

Példa kérés: `{"external_reference": "order-1001", "currency": "HUF", "buyer_name": "Example Customer Kft.", "buyer_country_code": "HU", "buyer_postal_code": "1051", "buyer_city": "Budapest", "buyer_address_line": "Example utca 1.", "lines": [{"description": "Consulting", "quantity": "2", "unit_price": "1000", "vat_rate_bp": 2700}]}`.

Példa válasz (`201`, új tervezet; az `expected_totals` `{"net": 2000, "vat": 540, "gross": 2540}` volt): `{"data": {"id": 1, "status": "draft", "invoice_number": null, "invoice_type": "normal", "external_reference": "order-1001", "currency": "HUF", "net_total": 2000, "vat_total": 540, "gross_total": 2540, "issued_at": null, "has_pdf": false}}`. Az azonos kulccsal és törzzsel küldött ismétlés `200`, azonos tartalommal, `Idempotent-Replayed: true` fejléccel.

`issue: true` esetén a jogosultságot a szerver a törzs ellenőrzése előtt nézi (`invoices:issue` nélkül `403`). Sandbox módban ilyenkor a tervezet létrejön, a válasz `409 sandbox_mode`, a `details.invoice_id` a tervezetet adja.

Státuszok: `201` új tervezet; `200` ismétlés vagy sikeres kiállítás; `202` a kiállítás bizonytalan (`uncertain`, lásd a 8. pontot); `400`, `403`, `409`, `413`, `422`, `429` a 7. pont szerint.

### `GET /invoices?external_reference=…` és `GET /invoices/{id}` (`invoices:read`)

Csak a **ugyanazzal a `client_key`-jel létrehozott** számla látható; minden más `404 invoice_not_found`. A lekérdezés a bizonytalan állapot egyeztetésére és az ismétlések ellenőrzésére való.

A `GET /invoices?external_reference=…` **egyetlen számla-objektumot** ad (`{"data": {…}}`, nem listát): találat esetén `200`, ha nincs ilyen hivatkozású (a saját `client_key` névterében létrehozott) számla, `404 invoice_not_found`; hiányzó vagy érvénytelen (`^[A-Za-z0-9._:-]{1,80}$` szerinti) `external_reference` esetén `422 validation_failed`. A lista-lekérdezés nincs.

### `GET /invoices/{id}/pdf` (`invoices:read`)

A kiállított számla archivált PDF-je (`application/pdf`, `Content-Disposition: attachment`). Ha a számla tervezet vagy a PDF még nincs archiválva: `404 pdf_not_available`; később újra lehet próbálni. **Sandbox módban minden számla tervezet, ezért a PDF-végpont ott mindig `404 pdf_not_available`: ez a helyes, várt eredmény**, és bizonyítja, hogy a végpont elérhető és a jogosultság rendben van; a `200 application/pdf` válaszhoz kiállított (`live` módú) számla kell, amit teszt nem készíthet. A PDF nem publikus URL, csak ezen a végponton át érhető el.

### `POST /invoices/{id}/issue` (`invoices:issue`)

Meglévő tervezet kiállítása; kötelező `Idempotency-Key` (külön kulcs a kiállításhoz, nem a létrehozás kulcsa; ajánlott forma: `issue-` + az `external_reference`, a 16–128 karakteres mintán belül); törzs nem kell. `invoices:issue` nélkül `403 insufficient_scope`; `sandbox` módban (a jogosultsággal) `409 sandbox_mode`. A kapuk (szolgáltató, eladói profil, dátumkapu, napi korlát) zárása esetén `409 issuing_unavailable`, a tervezet megmarad.

## 7. Hibamodell és kódok

Forma: `{"error": {"code": "snake_case", "message": "English text", "details": {…}, "request_id": "…"}}`. Az üzenet rövid és angol; a `details` csak mezőhibánál (mező → ok) és a számlához kötött konfliktusnál van (`invoice_id`: pl. `external_reference_conflict`, `sandbox_mode`, `idempotency_conflict` ha a kulcs már számlához tartozott); a számla azonosítóját nem minden 409 hozza, ezért a `details` meglétére ne építs kötelezően. A jogosulatlan esetek keretrendszer-szintű 404-ét nem JSON hibatörzs követi.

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
| 409 | `legacy_provider_retired` | a bérlő beállított szolgáltatója (Billingo, Számlázz.hu) a saját számlázó platform-szintű élesítése óta nem állíthat ki új számlát; a tervezet megmarad | a bérlő a saját számlázót állítsa be; kivétel csak a platform-főadmin felülbírálásával |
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
- **Ütközések sorrendje:** a `POST /invoices` előbb az `Idempotency-Key`-t nézi (azonos kulcs, eltérő törzs → `idempotency_conflict`, akkor is, ha az `external_reference` ugyanaz), csak új kulcsnál az `external_reference`-t (`external_reference_conflict`). Az `issue` végpont ismétlése ugyanazzal a kulccsal ugyanazt az eredményt adja `Idempotent-Replayed: true` fejléccel (sandboxban is: `409 sandbox_mode`).
- Az `external_reference` üzleti kulcs is: ugyanaz a rendelés új kulccsal sem készít második számlát (azonos tartalommal `200` a meglévő számlával és `Idempotent-Replayed: true` fejléccel, eltérővel `409 external_reference_conflict`).
- Képzés: WooCommerce: `external_reference` = a bolt azonosítója + rendelés azonosítója (pl. `woo-shop1:1001`). Stripe: a **számla** azonosítója (`in_…`, nem az esemény `evt_…`) + a cél (`wpcg:stripe-invoice:in_…:subscription_invoice`). A kulcs ugyanebből képezhető.
- **Bizonytalan állapot (`202`, `status: uncertain`): tilos új kulccsal vagy újra elküldeni.** A szolgáltatónál lehet már számla. Teendő: `GET /invoices?external_reference=…` időnként, amíg a státusz `issued` nem lesz, vagy emberi egyeztetés.
- Az idempotencia-sorok a számla élettartamáig élnek.
- Kulcsképzés: a létrehozás kulcsa lehet az `external_reference` származéka (pl. `create-` + hivatkozás), a kiállításé külön (`issue-` + hivatkozás); mindkettő feleljen meg a `^[A-Za-z0-9._:-]{16,128}$` mintának.

## 9. Újrapróbálás és időkorlátok

- Ajánlott `timeout` 10–20 mp, `connectTimeout` legfeljebb 5 mp, átirányítás **nem követve**. Helyi fejlesztői környezetben a hidegindítás utáni első hívás több másodpercig is tarthat: tesztnél az első hívás időkorlátja legyen nagyobb (pl. 60 mp). A `GET` hívások (köztük a `GET /self`) hálózati hiba vagy időtúllépés után biztonságosan újrapróbálhatók.
- Újrapróbálás csak hálózati hibára, `429`-re és `5xx`-re, **ugyanazzal a kulccsal és törzzsel**, exponenciális visszalépéssel (pl. 30 mp, 2 perc, 10 perc), a `Retry-After` tiszteletben tartásával. 4xx-re soha.
- Laravel kliensnél a hívás sorfeladatból fusson (`$tries`, `backoff`), ne a fizetési webhook tranzakciójában.

## 10. Korlátok

Tokenenként percenként 60 hívás, `POST`-ra 20; kiállításra percenként 20 (bérlőnként és tokenenként); hozzáférésenként napi kiállítási plafon (alap 200). `429` csak érvényes tokennek jár. Az érvénytelen tokenes kérések IP-nként percenként 30-ig számolódnak, de továbbra is 404-et kapnak.

Összegkorlát (a webes felülettel azonos): egy tétel nettó értéke (egységár × mennyiség) legfeljebb 99 999 999 999, a számla bruttó összege legfeljebb 999 999 999 999 a számla pénznemének fő egységében; ennél nagyobb bemenet `422 validation_failed`, nem készül tervezet.

## 11. Tesztelés

- **Éles számla kiállítása tesztből tilos.** Teszt csak `sandbox` módú hozzáféréssel fut; az indulásnál a `GET /self` `mode` mezőjét ellenőrizni kell, és ha nem `sandbox`, a teszt leáll.
- **Elvárt sandbox-eredmények:** létrehozás `201`, ismétlés `200` + `Idempotent-Replayed: true`, állapot-lekérdezés `200` (`status: draft`), PDF `404 pdf_not_available`; kiállítási kísérlet `invoices:issue` jogosultságú tokennel `409 sandbox_mode`, anélkül `403 insufficient_scope` (lásd az 5. pont sorrendjét). Mindkét kiállítási eredmény elfogadott sandbox-eredmény.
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
- `422`: a `details` mezőnként mondja meg az okot, pl. `{"error": {"code": "validation_failed", "message": "The request body is not valid.", "details": {"buyer_name": "required"}, "request_id": "…"}}`.
- `202` / `uncertain`: a 8. pont szerint egyeztetni, nem újraküldeni.
- `429`: a `Retry-After` után.

## 15. Verziózás és változásnapló

Az API verziója az útvonalban van (`v1`). Szabály: mezőt hozzáadni szabad, törölni vagy jelentését változtatni nem; új hibakód csak bővítés; törés új főverziót kap, az elavult verzió legalább egy kiadásig fut. Az API viselkedését módosító minden PR frissíti ezt az útmutatót, a verzióját és a változásnaplót; az egyezés-teszt (`PrivateApiGuideTest`) a végpontokat, a jogosultságokat, a hibakódokat és a módokat veti össze a kóddal.

| Dátum | Útmutató | Változás | Kit érint |
|---|---|---|---|
| 2026-12-14 | 1.3.0 | a tétel nettó értéke legfeljebb 99 999 999 999, a számla bruttó összege legfeljebb 999 999 999 999 (fő egységben); a korlát fölött `422 validation_failed` (eddig a nagy összeg `500 server_error`-t adhatott) | minden integráló |
| 2026-12-09 | 1.2.0 | pontosítások az átvételi teszt (terv 18.5) két köre alapján: az ellenőrzések sorrendje (sandboxban `invoices:issue` nélkül `403`), a pénzegység (legkisebb egység, ISO 4217) és a kerekítés, a keresés válasza, mezőtípusok, teljes példa-válasz, a `can_issue` jelentése, az ütközések sorrendje, `Content-Type`, időkorlát, sandbox-elvárások a PDF-re és a kiállításra; **nincs viselkedésváltozás** | minden integráló |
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
errors: currency_unsupported external_reference_conflict idempotency_conflict idempotency_key_required insufficient_scope invoice_not_found issuing_unavailable legacy_provider_retired malformed_request not_found payload_too_large pdf_not_available rate_limited request_in_progress sandbox_mode server_error totals_mismatch validation_failed vat_code_required
```
