# Pos modul – részletek

A modul `AGENTS.md`-jéből kiszervezett szakaszok, változatlan tartalommal. A rövid, kötelező rész: [`modules/Pos/AGENTS.md`](../../../modules/Pos/AGENTS.md). A napló: [`handoff-log.md`](handoff-log.md).

## Jelenlegi állapot (2.0.0, fejlesztés alatt)

- `pos_sales` (kriptográfiailag véletlen `receipt_token`), `pos_sale_lines`, `pos_returns`, `pos_return_lines`, `pos_daily_closings` táblák; modellek a `BelongsToTenant` traittal.
- `/app/pos` oldal: telephely- és vevőválasztás, dinamikus tételek, ország szerinti Core ÁFA-törzsválasztó, készletkiadás (`StockLedger`), készpénz/kártya fizetés, visszajáró, eladáslista; a `receipt_token` **soha** nem kerül a lista- (`index`) és részlet- (`show`) válaszba.
- Nyugta: `/app/pos/sales/{sale}/receipt` (jogosultsághoz kötött nyomtatási nézet) és nyilvános `/receipt/{token}` (`throttle:receipt`, érvénytelen tokenre 404); `pos/Receipt` Vue oldal `@media print` stílussal és `BaconQrCode` alapú SVG QR-kóddal (`data:image/svg+xml;base64,...`).
- Részleges visszárú és teljes sztornó: `/app/pos/sales/{sale}` (`Show`), `POST /app/pos/sales/{sale}/returns` és `POST /app/pos/sales/{sale}/storno`; `lockForUpdate()` az eladáson és a tételeken, egész számú `Money` + `VatCalculator` arányos számítás (`net + vat === gross`), készlet-visszavételezés a `StockLedger`-en, készpénzes visszatérítés a `CashBook::recordRefund`-on át (elégtelen kasszaegyenlegnél / zárt kasszánál teljes visszagördülés lefordított hibával).
- Napi zárás: `/app/pos/closings` (`Closings`), `POST /app/pos/closings`, `/app/pos/closings/{closing}` (`ClosingShow`); időszaki/napi előnézet és mentett zárás ÁFA-kulcsonkénti és fizetési módonkénti bontással, valamint a `CashBook::dailySummary` napi kasszaállapotával összekapcsolva.
- Új eladás és visszáru egy tenanton belüli tranzakciós bizonylatsorozatból kap `FT-000001` alakú `receipt_number` értéket. A visszáru külön módosító-bizonylat számot kap, és a `sale_id` az eredeti eladáshoz köti. Korábbi sorok sorszáma null marad; nem következtetünk belső adatbázis-azonosítóból. A prefix jelenleg alapértelmezett `FT-`, beállítási felület még nincs.
- Időzóna: a megjelenített időpontok (`completed_at_formatted`, `returned_at_formatted`, `closed_at_formatted`, a nyilvános nyugtán is) a Core `TenantTimezone` szerinti bérlői időzónában készülnek (hiányzó profil vagy érvénytelen érték: `Europe/Budapest`); a nyers `*_at` ISO érték és a tárolás UTC. **A napi zárás napi határa és a „mai nap” is a bérlői időzónában számol** (lásd „Napi zárás időzónája és átállás”); az eladás-/visszárú-lista `between` napi határa a hívó `CarbonImmutable` időzónáját követi (a ReceiptData Budapest), a `SaleController` ÁFA-opciólistájának napja és a `Checkout` ÁFA-kulcsának napja (magyar bérlőnél Budapest) **nem változott**.
- Súgó: `/app/pos/help` (`pos/Help`), en/hu.
- Nincs feature flag: a Tulajdonos, a Vezető és a Pénztáros számára teljes szelet; a Könyvelő a napi zárásokat olvashatja (`pos.closings.view`).
## Adatalanyi jogok (7a. S7)

- `Privacy\SalePersonalDataSource` és `Privacy\SalePersonalDataEraser` (`customer` tárgy, `priority()` 50): az export a vevőhöz kötött eladásokat adja (azonosító, bizonylatszám, idő, fizetési mód, összeg, megjegyzés). Törléskor az eladás számviteli bizonylatként marad, a `customer_id` hivatkozás is, csak a szabad szövegű `note` ürül; az eredmény `retained` darabszám, jogalap `accounting_records`.

- `Privacy\SaleTenantData` (S8; `TenantDataEraser`, `priority()` 50): a munkaterület törlésekor a bérlő eladásainak szabad szövegű megjegyzése ürül; az eladás és a bizonylat marad (`retained`, jogalap `accounting_records`).

- `Privacy\ExpiredSaleAnonymizer` (`ExpiredRecordAnonymizer`, szabály `pos.sales`): a számviteli idő lejárta után az eladás (`completed_at`) vevő-hivatkozása, megjegyzése és a pénztáros azonosítója, a visszáru (`returned_at`) oka és készítője, a napi zárás (`closing_date`) megjegyzése és készítője ürül, az eladás- és visszáru-sorok leírása `[anonymized]` lesz; az összegek és a bizonylatok maradnak. A `pos_offline_conflicts` nincs érintve. Az `ft:retention:anonymize-expired` hívja.

## Elfogadási feltételek

| # | Adott | Amikor | Akkor | Ellenőrzi |
|---|---|---|---|---|
| 1 | A és B bérlő, B-nek eladása/visszárúja/zárása | A listáz vagy lekér | B adatai nem látszanak, közvetlen lekérésre 404 | Teszt |
| 2 | A felhasználója | B telephelyére/vevőjére hivatkozik | 422, nem keletkezik eladás | Teszt |
| 3 | Vezető vagy Pénztáros | készpénzes eladást rögzít | a nettó/ÁFA/bruttó helyes, a visszajáró számol, 64 hex karakteres `receipt_token` készül | Teszt |
| 4 | eladás készült | az eladáslistát vagy részletet (`index`/`show`) lekéri | a `receipt_token` nem szerepel a válaszban | Teszt |
| 5 | érvényes `receipt_token` | vendég lekéri a `GET /receipt/{token}` végpontot | 200, nyugta és QR; hibás tokenre 404 | Teszt |
| 6 | katalógus-tételes eladás | részleges visszárút vagy sztornót rögzít | a készlet nő, a nyitott kassza csökken, túlmennyiség és dupla sztornó 422 | Teszt |
| 7 | készpénzes eladás, kevés pénz a kasszában | készpénzes visszatérítést küld | 422 lefordított hibával, a visszárú és a készlet is visszagördül | Teszt |
| 8 | eladások vegyes ÁFA-val és visszárúval | napi zárást készít | az ÁFA-kulcs, fizetési mód és kasszaösszesítő pontos; duplikált zárás 422 | Teszt |
| 9 | Könyvelő | eladna, visszavételezne vagy zárna | 403; a napi zárást (`pos.closings.view`) viszont látja | Teszt (mátrix) |
| 10 | sikeres eladás / visszárú / zárás | lefut | `pos.sale.completed` / `pos.sale.returned` / `pos.closing.created` audit | Teszt |
| 11 | magyar forintos készpénzes eladás, bruttó 1273 Ft | fizetés 1275 Ft-tal | `rounding_total = 2`, a visszajáró a 1275-höz mért, a kasszába 1275 kerül; 1274 Ft átvett készpénz 422 | Teszt (`CashRoundingSaleTest`) |
| 12 | bankkártyás eladás vagy készpénzes sztornó | lefut | kártyánál nincs kerekítés; készpénzes sztornó pontosan nullázza a kasszát, a kártyás visszatérítés nem | Teszt (`CashRoundingSaleTest`, `CashRoundingTest`) |

## Készpénz-kerekítés (2026-12-07)

**Szabály.** Magyar forintos (`HUF`) készpénzes fizetésnél a fizetendő bruttót 5 forintra kerekítjük: az utolsó számjegy 0, 1, 2 -> 0; 3, 4, 5, 6, 7 -> 5; 8, 9 -> 10 (a különbözet legfeljebb ±2 Ft). Bankkártyás fizetésnél és más pénznemnél nincs kerekítés. A számítás helye: `Pos\Sales\CashRounding` (tiszta függvény; negatív összegnél az abszolút érték kerekedik, az előjel marad).

**Adat.** `pos_sales.rounding_total` és `pos_returns.rounding_total` (egész, alapérték 0): `fizetendő - bruttó`, előjeles, a bizonylat bruttójával azonos előjel-konvencióban (a visszáru bruttója pozitív). A `gross_total`, a `net_total` és a `vat_total` **nem változik**: a kerekítés nem ÁFA-alap, `net + vat = gross` marad. `fizetendő = gross + rounding`. A régi sorok 0-t kapnak.

**Folyamat.**
- Eladás: `paid_total` (átvett készpénz) legalább a fizetendő; `change_total = paid - fizetendő`; kevesebb 422 (`cash_short`). A kasszába a fizetendő összeg kerül (`SaleCompleted::roundingTotal`, `RecordCashSale`).
- Visszárú és sztornó: a visszatérítés módja szerint kerekedik (készpénznél a fizetendő összeg, kártyánál nem). Egy készpénzes eladás teljes készpénzes sztornója ezért pontosan nullázza a kasszát; a kártyára visszatérített készpénzes eladás a kerekítési különbözetet a fiókban hagyja. A részleges visszárúk külön-külön kerekednek (visszárúnként legfeljebb ±2 Ft eltérés az eredeti fizetett összegtől).
- Nyugta (`pos/Receipt`): a bruttó alatt külön `Kerekítés` és `Fizetendő` sor, ha a kerekítés nem 0. Az eladás- és visszárú-JSON `rounding_total`, `payable_total` (eladás) és `*_formatted` mezőket ad.
- Napi zárás: a fizetési mód szerinti bontás soronként `salesRounding` és `returnsRounding` (a zárás JSON-jában `sales_rounding`, `returns_rounding`); a felületen `Kerekítés` és `Fizetett` oszlop. A kasszaösszesítő a Cash tényleges mozgásaiból jön, ezért eleve a kerekített összegekkel számol.

**ReceiptData.** A `RECEIPT_DATA_POS_CASH_ROUNDING_READY` előfeltétele ezzel teljesült a POS oldalán. A ReceiptData a K9 óta a POS `SaleData::roundingTotal` és `SaleReturnData::roundingTotal` mezőjét használja (a fizetési módból és a bruttóból származtatott kerekítés megszűnt), és az offline eszközsorozat (`FT-D01-000017`) sorszámát egy sorozatként befogadja. Élesben igazolni kell, mielőtt a `RECEIPT_DATA_POS_CASH_ROUNDING_READY` `true` lesz (tulajdonosi lépés).

## Kassza beállítások és kézi tétel (K2)

- Beállítások: `pos_settings` (`tenant_id`, `key`, `value`; unique `tenant_id`+`key`), a `Settings\PosSettings` olvassa és írja, a kulcsok kódban rögzítettek (`pos.sale_sound.enabled`, `pos.manual_line.requires_approval`), az ismeretlen kulcs nem írható. Alapérték: kikapcsolva. A hang csak akkor él, ha a `pos.sale-sound` flag is aktív (alapból nem).
- Kézi tétel: a cikkszám nélküli sor. `is_manual` az eladás- és a visszárú-tételen (a visszárú az eredeti tételtől örökli). Felvétele `pos.sales.manual-line` jog (tulajdonos, vezető, pénztáros); ha a `pos.manual_line.requires_approval` be van kapcsolva, `pos.sales.approve-manual-line` is kell (tulajdonos, vezető). Jog nélkül a kérés 403, az eladás nem jön létre. Az eladás oldala a `canUseManualLines` és a `manualLineRequiresApproval` Inertia-propokból tudja, mit mutasson.
- Ár alapja: a sor `price_basis` mezője `net` (alapérték) vagy `gross`; bruttónál az ÁFA a `VatCalculator::fromGross` szerint számol, a nettó egységár a nettóból visszaosztott érték. A tételek összege és a bruttó ugyanúgy a sor (mennyiség × egységár) bruttója.
- Napi zárás: külön „Kézi tételek” csoport (eladott és visszavett kézi tétel darabszáma és bruttója) az előnézeten és a mentett záráson (`manual_summary` JSON, nullable; a régi zárások 0-val olvasódnak).
- Feature flag és beállítás (a `ft-feature-flags` skill szerint): a `pos.sale-sound` flag dönti el, hogy a hangjelzés kapcsolója egyáltalán megjelenik-e; kikapcsolt flagnél a Beállítások oldalon a kapcsoló nincs ott, a kliens nem szólaltat meg hangot, és a szerver a `sale_sound_enabled` mezőt figyelmen kívül hagyja (fail-closed, a tárolt érték nem változik). Eltérés a skill mintájától, indoklással: a `/app/pos/settings` útvonal **nincs** a flag mögött (nem 404), mert ugyanezen az oldalon él a kézi tétel jóváhagyási beállítása, amely nem flaggelt; csak a hangkapcsoló és a hang flaggelt. A két érték (`flag && beállítás`) együtt dönt, a flag kikapcsolása a beállítás értékét nem törli.
- Audit: a beállítás módosítása `pos.settings.updated` (a módosult kulcsok a kontextusban), az eladás eseménye (`SaleCompleted`) a kézi tételek számát és bruttóját is hordozza.

## Offline: eszközök és szinkron-API (K3, `pos.offline` flag)

- Eszköz: `pos_devices` (bérlőnként `device_number` 1-től, egy telephely, párosítókód-hash, eszköz-token hash, `last_contact_at`, `session_started_at`, `session_anchor_at`, `last_receipt_serial`, `last_device_sequence`). A felvétel és a kezelés JSON-végpontokon (`GET/POST /app/pos/devices`, `POST /app/pos/devices/{id}/pairing-code`, `DELETE /app/pos/devices/{id}`, `pos.devices.manage` jog, `feature:pos.offline`); a felület a K5 szelet. A párosítókód 8 karakter (`ABCDEFGHJKLMNPQRSTUVWXYZ23456789`), 15 percig érvényes, egyszer használható, HMAC-hash (`APP_KEY`) tárolt; a token 64 hex, csak a SHA-256 hash tárolt. Az eszközt párosító felhasználó az eladások `actor_id`-ja.
- API (`modules/Pos/routes/api.php`, nincs `web`/CSRF/munkamenet): `POST /api/v1/pos/pair` (`throttle:pos-pair`, 5/perc IP-nként), majd `Authorization: Bearer <token>` mellett (`throttle:pos-api`, 300/perc tokenenként): `GET ping`, `POST sales`, `POST returns`. A token a webes útvonalakra nem jó, a webes munkamenet az API-ra nem. A visszavont vagy ismeretlen token 401, a kikapcsolt `pos.offline` flag a bérlőnél 404; a `pair` is a flag mögött van: kikapcsolva 404, és a kód nem fogy el (a kód bérlőjének flagje számít). A kérés `tenant_id`-ját a szerver nem olvassa; bérlő és telephely a tokenből jön.
- Eladás (`POST sales`): `client_uuid`, `device_sequence`, `receipt_number` (`FT-D<eszköz 2+ jegy>-<6-9 jegy>`, az eszköz előtagjával; a 99 feletti eszközszám szélesebb előtagot kap), `receipt_token` (64 hex), `device_completed_at`, `payment_method`, `cash_received`, `customer_id`, `note`, `lines` (mint az online eladásnál). Válasz: `201` (új), `200` (ismétlés, `status: replayed`), `202` (`status: conflict`, `conflict.reason`). Az érvénytelen kérés `422`, nem kerül a sorba. Az ismételt küldés a `(tenant_id, client_uuid)` egyediségen alapul.
- Visszárú (`POST returns`): `client_uuid`, `device_sequence`, `receipt_number`, `device_completed_at`, `sale_client_uuid`, `type` (`partial` | `storno`), `refund_method`, `reason`, részleges visszárúnál `lines: [{line_no, quantity}]` (`line_no` az eladás tételeinek 1-től számozott sorrendje). Csak ugyanazon eszköz eladására; egyébként `unknown_sale`.
- 12 órás korlát: az eszköz **munkamenete** egymást követő kérésekből áll (5 percnél nagyobb szünet új munkamenetet nyit: `session_anchor_at` = az előző munkamenet utolsó érintkezése, `session_started_at` = most). Egy eladás elfogadott, ha `device_completed_at ≥ session_started_at − 5 perc` (a kapcsolat alatt készült), vagy `device_completed_at ≤ session_anchor_at + 12 óra` (az offline időszak az utolsó érintkezéstől számított 12 órán belül). Egyébként `offline_window_exceeded`; a szerveridőnél 5 percnél későbbi eszközidő `clock_in_future`, a `session_anchor_at − 12 óránál` korábbi (visszaállított vagy 1970-es óra) `clock_in_past`. Ugyanez a visszárúra is (közös `timeAndNumberProblem`). Az ÁFA-kulcs napját a `SaleVatDate` a bérlő időzónájában (`TenantTimezone`) számolja, az előellenőrzés és a `Checkout` ugyanazt használja; ismeretlen kulcs `unknown_vat_rate` ütközés, nem 500. Elfogadáskor hihetetlen eszközidő helyett a szerveridő számít; a tárolt `device_completed_at` a TIMESTAMP tartományba szorított.
- Ütközés-sor (`pos_offline_conflicts`, egyedi `(tenant_id, client_uuid)`): `offline_window_exceeded`, `clock_in_future`, `clock_in_past`, `closed_day`, `invalid_location`, `unknown_vat_rate`, `receipt_number_conflict`, `token_collision`, `invalid_sale`, `unknown_sale`, `invalid_return`. Elfogadható (a Vezető/Tulajdonos `POST /app/pos/conflicts/{id}/accept`): `offline_window_exceeded`, `clock_in_future`, `clock_in_past`, `closed_day` (`completed_at` = szerveridő), `unknown_sale` (újrapróbálás); a többi csak elvethető (`/reject`). Az ütközés nem állítja meg az eszköz sorát; a feloldott ütközés payloadjából a `receipt_token` törlődik; a döntések auditáltak (`pos.offline.conflict_recorded|accepted|rejected`), az eszközé is (`pos.device.created|paired|pairing_code_issued|revoked`).
- Megőrzött eladás jelölései (`pos_sales.offline_flags`, `pos_returns.offline_flags`): `negative_stock` (a készletmozgás `allowNegative`-vel megy), `product_unknown` (ismeretlen/inaktív cikkszám: `product_id = null`, `pos_sale_lines.unknown_sku`), `sequence_gap` (a nyugtaszám nem az előző + 1), `cash_not_recorded` (nincs nyitott kassza: a készpénzmozgás kimarad, a Vezető pótolja). A vevő által fizetett ár nyer; az ÁFA-kulcs az eszköz eladási napjára oldódik fel.
- Katalógus-végpont (`GET /api/v1/pos/catalog`, K4): lásd a következő szakaszt.

## Kassza terminál (PWA, K4, `pos.offline`)

- **Belépő:** `GET /pos-terminal` (nyilvános, bérlő-független héj: `web` csoport, `AddSecurityHeaders`, nincs `auth`), külön Vite-belépő (`resources/js/pos-terminal/main.ts`, Vue 3, nem Inertia). A héj nem tartalmaz adatot; a `pos.offline` flag az API-n érvényesül (a kikapcsolt flag a `pair`-t és a tokenes végpontokat 404-gyel zárja), ezért a flag nélküli bérlőnek a terminál párosítás nélkül használhatatlan. `GET /pos-terminal/manifest.webmanifest` (`standalone`, `scope` és `start_url` `/pos-terminal`, ikonok `public/pos-terminal/`; az ikon ideiglenes, a végső arculat a márkakönyvből jön) és `GET /pos-terminal/sw.js` (a `TerminalAssets` generálja a `resources/terminal/sw.js` sablonból: verzió = a precache-lista hash-e, lista = a héj, a manifest, az ikonok és a Vite-manifest `main.ts` belépőjének fájljai, CSS-e, importjai és dinamikus importjai, vagyis a nyelvi csomagok; `Service-Worker-Allowed: /pos-terminal`, `Cache-Control: no-cache`). A betűtípusok (`woff2`) az első használatkor kerülnek a gyorsítótárba. A SW csak a `/pos-terminal` navigációt (hálózat előbb, hiba esetén a tárolt héj) és a precache-elt fájlokat kezeli; az `/api/` kéréseket nem érinti.
- **Katalógus:** `GET /api/v1/pos/catalog?updated_after=&after_id=&limit=` (legfeljebb 500) a `ProductCatalog::changedSince` lapozott, `(updated_at, id)` kulcsú különbségét adja (az első lekérdezésnél az archiváltak nélkül, különbségnél az archiváltak `active: false`-szal, hogy a kliens törölje őket), a bérlő pénznemét (`currency.code`, `fraction_digits`), az ÁFA-kulcsokat, az eszköz telephelyét és a csilingelés beállítást (`pos.sale-sound` flag és `pos.sale_sound.enabled`). Az ár a `salePriceGross`, ennek hiányában a `salePriceNet` (`price_basis`); ár nélküli terméknél a kliens kézi árat kér. A kérés szerverkapcsolatnak számít (a 12 órás korlát horgonya).
- **Kliens:** IndexedDB (`meta`, `products`, `documents`). Az eladás és a visszárú **egy tranzakcióban** kap nyugtaszámot (`FT-D01-000017`) és `device_sequence`-et a helyi számlálóból, és kerül `pending` állapotban a sorba; a sor FIFO-ban szinkronizál (`201/200` → `synced`, `202` → `conflict` az okkal, `422` → `invalid`; hálózati, 5xx, 429, 401 és 404 hiba megállítja, a többi marad `pending`). Az eladás gross-alapú tételsorokat küld (`price_basis`), a végösszeget a szerver számolja újra; a kliens ugyanazt a felezőfelfelé kerekítést és az 5 Ft-os készpénz-kerekítést használja a megjelenítéshez. Párosítás: `POST pair`, a számláló `max(helyi, device.last_receipt_serial)`-ról indul; más eszköz párosítása küldetlen eladások mellett tiltott.
- **12 órás zár (kliens):** az utolsó szerverkapcsolat `(serverTime, deviceTime)` párja minden sikeres API-válasznál frissül; 12 óra után, vagy ha az óra több mint 1 percet visszaugrott az utolsó kapcsolat elé, az eladás és a visszárú zárolt (a szinkron tovább megy); az utolsó órában figyelmeztetés. Az első kapcsolatig szintén zárolt.
- **Offline visszárú:** csak a helyi eszköz tárolt eladására (30 napig őrzött `synced`, illetve `pending` eladás), `line_no`-val, mennyiség a még visszavehető keretig; a teljes sztornó a megmaradt mennyiségeket veszi vissza. Érvénytelen (`invalid`) visszárú nem csökkenti a keretet.
- **Nyugta:** a helyi nyugta nyomtatható (`window.print()`), a QR a kliens saját, szerverrel egyező QR-kódolójával készül (`qr.ts`: bájt mód, M szint, 1–10. verzió; ellenőrzése a szerver `bacon/bacon-qr-code` kimenetével) és a kliensen generált tokenből a `/receipt/<token>` nyilvános nyugtára mutat (a szinkron után él). A QR ékezet nélküli (ASCII) URL-re való.
- **Csilingelés:** a `playSaleSound` (WebAudio, nincs hangfájl, offline is szól) a beállítás szerint.
- **Nincs a K4-ben:** szabad szövegű kézi tétel és vevőválasztás offline (a eszköznek nincs felhasználója, a jogosultság-ellenőrzés a K5/PIN-es pénztáros szelet), eszközkezelő és ütközéskezelő felület (K5), vevőkijelző (K6), kamera (K8). Felületi próba böngészőben nem történt (lásd a naplót).
- **Tesztek:** PHP: `TerminalCatalogApiTest`, `TerminalShellTest`; JS (vitest, `npm run test:js`, CI `frontend` lépés): pénz- és kerekítés-, 12 órás zár-, QR- (a szerver QR-jével azonos mátrix), szinkron- és dokumentum-tesztek.

- **QA-javítások (a K5 PR-ban):** (1) a visszavont vagy lejárt token (401) után a terminál nem veszíti el a sort: a fejléc alatt új párosítókód adható meg (`RepairForm`), ugyanazon eszköz újrapárosítása megtartja a függő eladásokat és a számlálókat, másik eszköz párosítása függő sor mellett továbbra is tiltott (`pairing.ts`); (2) a 12 órás zár a szerver `window_hours` értékét használja (hiányában 12 óra); (3) a `manifest.webmanifest` a service workerben hálózat-első (offline a gyorsítótárból); (4) az `invalid_return` okú ütközött visszárú nem foglalja le a helyi visszavehető mennyiséget (a Vezető elutasítása után a keret ezért nem marad lefoglalva), más okú ütközés a döntésig lefoglalja; (5) a vonalkód-keresés követi a szerver kanonizálását (szóköz, kötőjel, `.0` levágása, UPC-A és EAN-13 ugyanaz a kulcs, `barcode.ts`), a 30 napnál régebbi szinkronizált bizonylatok törlése után a lista frissül, a 429 és az 5xx hibához külön szöveg tartozik.

## Eszköz- és ütközéskezelő felület (K5, `pos.offline`)

- **Oldalak:** `GET /app/pos/devices` (`pos/Devices.vue`) és `GET /app/pos/conflicts` (`pos/Conflicts.vue`), `auth`, `verified`, `tenant`, a `pos.offline` flag és a `pos.devices.manage` jog mögött (Tulajdonos, Vezető); a sidebar két menüpontja ugyanezekhez kötött. A kontrollerek a JSON-ágat (`wantsJson` és nem Inertia) változatlanul adják, a többi kérés oldalt kap; a módosító kérések az oldalra irányítanak vissza és `toast` flasht küldenek.
- **Eszközök:** felvétel névvel és aktív telephellyel (ismeretlen vagy inaktív telephely validációs hiba), állapot (párosítva, nincs párosítva, visszavonva), utolsó kapcsolat, az eszköz nyugtaszám-előtagja és a kiadott nyugták száma, új párosítókód (bármely eszközhöz; a visszavont eszköz újra párosítható) és visszavonás megerősítéssel. A kód a session flash-ében (`pos_pairing`) utazik, csak a következő oldalbetöltésben látható, az URL-ben nem szerepel.
- **Ütközések:** szűrő állapot szerint (függőben, elfogadva, elutasítva; a függőben számlálóval), az ok, az eszköz neve, a nyugtaszám, az eszköz ideje, a fizetési mód és a tételek (a `receipt_token` kimarad); elfogadás csak az `acceptable()` okoknál, elutasítás megjegyzéssel; az elfogadott eladás a `sale_id`-ra mutat. Már eldöntött ütközésnél, illetve ha az elfogadás újra ütközik, hiba-toast jelenik meg.
- **Tesztek:** `OfflineAdminPagesTest` (lista, átirányítás, a kód egyszeri megjelenése, hibás telephely, jogosultság, ütközés elfogadása és elutasítása, kétszeri döntés, a JSON-alak).

## Vevőkijelző (K6, `pos.customer-display`)

- **Flag:** `pos.customer-display` (alapból kikapcsolva); a kikapcsolt flag a kijelző végpontjait 404-gyel zárja, a katalógus `settings.customer_display` hamis, és a terminál nem mutatja a gombokat. A flag a `pos.offline` mellett kell.
- **Második képernyő (ugyanaz az eszköz):** a terminál „Vevőkijelző” gombja egy előugró ablakban megnyitja a `/pos-terminal/display` oldalt (ugyanaz a héj és service worker; a `main.ts` az útvonal szerint a `DisplayApp.vue`-t tölti). A kassza a kosarat és a végösszeget a `vendolum-pos-display` `BroadcastChannel`-en küldi (`state` üzenet; a kijelző nyitáskor `hello`-t küld, erre a kassza újraküldi az állapotot). Offline is működik.
- **Tablet (szerveren át, csak online):** a kassza (eszköz-tokennel) `POST /api/v1/pos/display/pairing-code`: 8 karakteres, 10 percig érvényes, egyszer használható kód; a tablet `POST /api/v1/pos/display/pair` (`pos-pair` throttle) kijelző-tokent kap (12 óra, a kivonata a cache-kulcs); a kassza az állapotot `PUT /api/v1/pos/display` hívással tölti fel (300 ms debounce); a tablet másodpercenként `GET /api/v1/pos/display/state?version=` (200 az új állapottal, 204 ha nem változott, 401 ha a token lejárt vagy az eszköz visszavonva). Nincs tábla és migráció: a `DisplayRelay` a Cache-ben tárol (élesben Redis), a lejárt állapot magától eltűnik.
- **Tartalom:** csak előformázott szöveg (tételnév, mennyiség, sorösszeg, fizetendő, kerekítés, kapott, visszajáró, a nyelv); a szerver validálja (legfeljebb 50 sor, hosszkorlátok, `receipt_url` csak http/https) és nem számol. Eladás után a kijelző megköszöni a vásárlást és a nyilvános nyugta QR-ját mutatja (a link a szinkron után él).
- **Tesztek:** PHP `DisplayApiTest` (flag, párosítás, egyszeri kód, verziózott lekérdezés, visszavonás, bérlő- és eszköz-elkülönítés, validáció, a katalógus mezője, a héj kiszolgálása); vitest `display.test.ts` (állapotépítés, csatorna, debounce).

## E-mailes digitális nyugta (K7, `pos.receipt-email`)

- **Flag:** `pos.receipt-email` (alapból kikapcsolva); kikapcsolva az útvonal 404, az offline szerver figyelmen kívül hagyja a címet, a katalógus `settings.receipt_email` hamis, és a felület nem mutat mezőt.
- **Online:** `POST /app/pos/sales/{sale}/receipt-email` (`email`; `pos.sales.view` jog; `pos-receipt-email` throttle, 20/perc felhasználónként) → `ReceiptEmailer::sendForSale` sorba állítja a `ReceiptMail`-t (`pos::mail.receipt.*`, hu+en; tételek, nettó, ÁFA, kerekítés, fizetett összeg, a nyilvános nyugta hivatkozása). JSON-ra 202, oldalról átirányítás toasttal. Az eladás oldalán (`pos/Show.vue`) egy címmező.
- **Offline:** a terminál eladásához opcionális `receipt_email` (a mező csak a flag mellett látszik, kliens-oldali formai ellenőrzés; a szerver `email:rfc`, legfeljebb 190 karakter). Az `OfflineSynchronizer` az eladás **első rögzítésekor** (201, illetve az ütközés elfogadásakor) állítja sorba a levelet, az újraküldésre (200) nem; a küldési hiba nem buktatja a szinkront (`report()`).
- **Adatvédelem:** a cím nem kerül adatbázis-oszlopba. A kliens IndexedDB-jéből a szinkron után, az ütközés `payload`-jából az elfogadáskor és az elutasításkor törlődik (a `receipt_token`-nel együtt); az audit (`pos.receipt.emailed`) csak maszkolt címet (`b***@example.com`) és a forrást (`online`/`offline`) rögzíti.
- **Tesztek:** `ReceiptEmailTest`; vitest: a payload és a törlés szinkron után.

## Mobil leltár (K8, `pos.mobile-count`)

- **Flag:** `pos.mobile-count` (alapból kikapcsolva, `pos.offline` mellett); kikapcsolva a két végpont 404, a katalógus `settings.mobile_count` hamis, és a terminál nem mutat leltár fület.
- **Szerver (eszköz-tokennel, `pos-api` throttle):** `GET /api/v1/pos/stock-take` az eszköz telephelyének nyitott leltárát adja (`stock_take: {id, note, opened_at, counted: [{product_id, quantity}]}` vagy `null`); `PUT /api/v1/pos/stock-take/counts` (`stock_take_id`, 1–500 `counts`: `product_id`, `quantity` legfeljebb 3 tizedessel, a vessző pontra váltva) a számlálást az `InventoryContractsStockTakes::count` hívással rögzíti (utolsó írás nyer, így az újraküldés felülír). Válasz 200 `status: ok` és tételenkénti `results` (`counted`, `unknown_product`, `not_open`, `invalid_quantity`); idegen telephelyű vagy bérlőjű leltárra `unknown_stock_take`, lezárt leltárra `not_open`, mindkettő 409. A leltárat nem a POS nyitja és nem is zárja: a készletkorrekciót az Inventory végzi a leltár lezárásakor.
- **Terminál:** a számlálás fül (`CountScreen.vue`, `useCounting.ts`) a nyitott leltárat tölti le, a helyi számlálás az IndexedDB `meta` tárban (`count` kulcs, sémaváltás nélkül) él, így offline is folytatható; a küldés online, kézi gombbal. Beolvasás: `BarcodeDetector` + `getUserMedia` (`scanner.ts`), azonos vonalkód között várakozási idővel; nem támogató böngészőben vagy megtagadott engedélynél kézi vonalkód- és SKU-bevitel marad.
- **Fejléc:** az `AddSecurityHeaders` a `/pos-terminal` útvonalakra `camera=(self)` Permissions-Policy-t küld, minden más oldalon a kamera továbbra is tiltott.
- **Tesztek:** PHP `MobileCountTest` (flag, telephely-szűrés, felülírás, ismeretlen termék, lezárt és idegen leltár, validáció, bérlő-elkülönítés, katalógus-mező, Permissions-Policy); vitest `count.test.ts`, `scanner.test.ts`.

## Napi zárás időzónája és átállás

**Szabály.** A zárás napja a bérlő Core `TenantTimezone` szerinti naptári napja; az ablak `[nap 00:00, következő nap 00:00)` helyi időben, UTC-re váltva és félig nyitva (`>=` kezdet, `<` vég) kérdezve, így a DST-átállási nap 23 (tavasz) vagy 25 (ősz) órás (magyar és román bérlő: 2026-10-25 25 óra, 2027-03-28 23 óra). A `closing_date` a helyi naptári nap. A „mai nap” (a záráslista alapértéke, a zárás dátum-alapértéke) szintén a bérlői időzóna szerinti. A bérlőt a `TenantContext` adja (`TenantTimezone::forTenant`), így sorfeladatban és kérésen kívül is ugyanaz; érvénytelen vagy hiányzó profilnál `Europe/Budapest`.

**Mit kapnak a lekérdezések.** Az eladás (`completed_at`), a visszárú (`returned_at`) és a kasszamozgás (`occurred_at`) ugyanazt az ablakot kapja: a POS közvetlenül, a Cash a `CashBook::windowSummary(startsAt, endsAt, locationId)` szerződéssel (új, additív; a `rangeSummary` ezt hívja, és mostantól a hívó `CarbonImmutable` időzónájában értelmezi a napot; UTC hívónál a viselkedés nem változott). A kasszaműszak akkor esik az ablakba, ha `opened_at < vég` és (`closed_at` NULL vagy `closed_at >= kezdet`).

**Mentett ablak.** A zárás elmenti a tényleges ablakot (`timezone`, `window_starts_at`, `window_ends_at`); a lezárt nap eredménye ezután a bérlői időzóna későbbi változásától függetlenül reprodukálható: egy már lezárt napra az előnézet a mentett ablakot használja, az ismételt zárás 422 (`already_closed`, a `scope_key` + `closing_date` egyediség változatlan).

**Átállás (expand / contract, nincs adatmásolás).**

| Lépés | Mi történik |
|---|---|
| N (ez a kiadás, expand) | Három új nullable oszlop a `pos_daily_closings`-on (`OnlineSchema` `INSTANT`). Az új zárás mindhármat írja. A régi zárásoknál NULL marad, ami **jelentés**: „az eredeti, alkalmazás-időzónájú (UTC) napi határ” – az ablak olvasáskor számolódik (`[closing_date 00:00, +1 nap)` UTC-ben, `legacy_utc_boundary = true`); a mentett összegek és a `closing_date` **nem változnak**. |
| N+1 | Semmi kötelező. Opcionálisan egy `Backfill` sorfeladat a NULL ablakokat `timezone = 'UTC'`-vel kitöltheti; a kód a NULL-t továbbra is ismeri. |
| N+2 (contract) | **Nincs.** Az oszlopok szándékosan nullable-k maradnak (a NULL a „régi határ” jelölő), `NOT NULL` nem lesz, oszlop nem törlődik. |

*Átmeneti szabályok* (`ClosingWindowResolver`, azonos `scope_key`-en belül; a `scope_key` szerinti `all` és `loc:X` zárások egymástól függetlenek):

1. Ha a kért nap ≤ a legutóbbi régi (NULL ablakú) zárás napja, a zárás a **régi UTC-határt** kapja (`timezone = 'UTC'`), így a visszamenőleges (kihagyott nap) zárás illeszkedik a régi szomszédaihoz, sem hézag, sem átfedés nem keletkezik.
2. Különben a bérlői időzóna szerinti ablak, amelynek eleje a meglévő zárások vége után kezdődik: az átállás utáni első zárás a legutóbbi régi UTC-zárás végén indul (pl. Budapest téli időben a régi 12-09 zárás 12-10 00:00 UTC-kor, azaz 01:00 helyi időkor végződik, az új 12-10 zárás ekkor kezdődik, és 22 órás). Így egy eladás sem szerepel két zárásban.
3. Ha a meglévő zárás az ablak végét fedi, a vég vágódik le; ha az ablak teljesen fedett vagy egy meglévő zárás az ablak belsejében van, a zárás 422 (`window_overlaps_existing`, a `date` mezőn).
4. A bérlő időzónájának későbbi módosítása ugyanígy kezelt (a szomszédos zárásokhoz vágás); sorrenden kívüli zárásnál a szomszédos zárások között határonként legfeljebb az időzóna-eltolódásnyi hézag maradhat, ami a tartományos előnézetben látszik (a tartományos előnézet nem vág).

**Következmények és ismert korlátok.**

- A záráslista `closing_date` oszlopa a helyi nap; a `closed_at_formatted` bérlői zónában formázott – a korábbi „00:30-kor lezárt nap előző napi `closing_date`” eltérés megszűnt új zárásoknál.
- Az átállás napján (és időzóna-váltáskor) a zárás ablaka rövidebb lehet 23–25 óránál; az ablak a zárás API-választ és az oldalt mutatja (`window.starts_at/ends_at`).
- Az egynapos előnézet ablaka megegyezik a mentett zárásével (a vágással és a régi UTC-szabállyal együtt, a `window.legacy_utc_boundary` jelölővel). Ha a zárás ablaka ütközne (`window_overlaps_existing`), az előnézet **nem** esik vissza vágatlan ablakra: üres ablakot (kezdet = vég), nulla összegeket és `warning` szöveget ad, hogy ne mutasson olyan számokat, amelyeket a mentés 422-vel visszautasítana. A több napos (tartományos) előnézet sima helyi-napi ablakot használ, vágás és figyelmeztetés nélkül.
- A régi (átállás előtti) határ definíciója explicit UTC (`ClosingWindow::legacyDay`, `timezone = 'UTC'`), nem az `app.timezone` konfigurációé. A régi szabállyal mentett visszamenőleges zárás `timezone = 'UTC'`-t kap, de nincs külön jelölő oszlopa, ezért a mentés után a `legacy_utc_boundary` csak a NULL ablakú (átállás előtti) sorokon igaz; mentés előtt az előnézeten igaz.
- Egyidejűség: a mentés `Cache::lock('pos:closing:{tenant}:{scope_key}')` zár alatt fut (a tranzakció a záron belül indul és commitol, így a szomszéd nap zárása már látja a mentett ablakot); a szomszéd zárások ablaka így nem menthető átfedéssel. 5 másodpercnyi várakozás után a mentés 422 (`closing_in_progress`). Éles környezetben a zár Redis-en (közös gyorsítótár) működik.
- Bevezetés: a változás feature flag nélkül, minden bérlőre egyszerre lép életbe (tulajdonosi döntés, 2026-12-06): a POS még nem volt kiadva éles bérlőknek, az átmeneti szabályok nem destruktívak (a régi zárások tartalma és `closing_date`-je nem változik).
- **ReceiptData / NAV:** a napi összesítő előnézete Budapest-naphoz kötött (`Europe/Budapest`), a NAV időmezői is magyar időt várnak; magyar bérlőnél, alapértelmezett időzónával a zárás napja és a ReceiptData napja azonos (teszt: `DailyClosingTimezoneTest`, az eladáslista `between` ugyanazt a napot adja). Ha egy magyar bérlő más időzónát választ, a kettő eltér; ezt a Core időzóna-beállítás szövege jelzi, a ReceiptData átállása külön döntés. NAV-hívás nem történt és nem is része a változásnak.
- A régi zárások tartalma (összegek, ÁFA- és fizetési bontás) bármilyen időzónában helyes maradt a saját UTC-határára; a változás visszamenőleg nem írja át őket.

## Import: visszavonás (I5)

- Az Import visszavonásához (I5) a `Pos\Import\SaleReferenceGuard` (`ImportRevertGuard`, `core.import.revert_guards` tag) jelzi, ha egy ügyfélre vagy termékre eladás hivatkozik; ilyen rekord a visszavonásnál nem törlődik. Részletek: Import `details.md`.

## Nyilvános szerződések

- `Contracts\SaleDirectory`: `find(id): ?SaleData`, `recent(limit = 20): list<SaleData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<SaleData>`; bérlőre szűrve, kontextus nélkül `MissingTenantContext`.
- `Contracts\ReturnDirectory`: `find(id): ?SaleReturnData`, `forSale(saleId): list<SaleReturnData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<SaleReturnData>`.
- `Contracts\DailyClosingDirectory`: `find(id): ?DailyClosingData`, `recent(limit = 30): list<DailyClosingData>`, `between(CarbonImmutable $from, CarbonImmutable $to): list<DailyClosingData>`.
- `DailyClosingData` az átállással három additív mezőt kapott (`timezone`, `windowStartsAt`, `windowEndsAt`, `legacyBoundary`): a mentett zárás tényleges, félig nyitott `[windowStartsAt, windowEndsAt)` időablaka (UTC-ben tárolva) és az időzónája; a régi zárásnál az UTC-nap, `legacyBoundary = true`. A `DailyClosingDirectory::between` továbbra is `closing_date` szerint szűr.
- `SaleData::roundingTotal` és `SaleReturnData::roundingTotal` (2026-12-07, additív): fizetendő - bruttó, előjeles; `PaymentBreakdownRow::salesRounding` és `returnsRounding` (alapérték 0).
- `Contracts\SaleData`, `SaleLineData`, `PaymentMethod` (`cash`, `card`), `ReturnType` (`partial`, `storno`), `SaleReturnData`, `SaleReturnLineData`, `DailyClosingData`, `VatBreakdownRow`, `PaymentBreakdownRow`, `ClosingCashSummary`, `ClosingCashSessionSummary`.

## Kiadott események

- `Events\SaleCompleted` (`tenantId`, `saleId`, `locationId`, `customerId`, `currencyCode`, `paymentMethod`, net/vat/gross, `roundingTotal`, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.
- `Events\SaleReturned` (`tenantId`, `returnId`, `saleId`, `locationId`, `type`, `refundMethod`, `currencyCode`, net/vat/gross, `roundingTotal`, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.
- `Events\DailyClosingCreated` (`tenantId`, `closingId`, `closingDate`, `locationId`, `currencyCode`, `salesCount`, `returnsCount`, net/vat/gross, `actorId`, `occurredAt`, `toAuditContext()`), a legfelső tranzakció commitja után.

## Figyelt események

- A saját `SaleCompleted`, `SaleReturned` és `DailyClosingCreated` eseményeit a `RecordPosAudit` naplózza (`pos.sale.completed`, `pos.sale.returned`, `pos.closing.created`). A Cash modul a `SaleCompleted`-et figyeli a készpénzes eladás mozgásához.

## Táblák

- `pos_sales` (`tenant_id`, `location_id`, `customer_id` nullable, `currency_code`, `payment_method`, net/vat/gross/paid/change, `rounding_total`, `note`, `receipt_number` nullable, `receipt_token` nullable unique, `actor_id`, `completed_at`).
- `pos_sale_lines` (`tenant_id`, `sale_id`, `product_id` nullable, `description`, `quantity`, `unit_price_net`, `vat_rate_basis_points`, nullable legacy mezők `vat_rate_code` és `vat_treatment`, net/vat/gross; egyedi `(tenant_id, id)`).
- `pos_returns` (`tenant_id`, `sale_id`, `location_id`, `receipt_number` nullable, `type`, `refund_method`, `currency_code`, net/vat/gross, `rounding_total`, `reason`, `actor_id`, `returned_at`).
- `pos_return_lines` (`tenant_id`, `return_id`, `sale_line_id`, `product_id` nullable, `description`, `quantity`, `unit_price_net`, `vat_rate_basis_points`, nullable legacy mezők `vat_rate_code` és `vat_treatment`, net/vat/gross).
- `pos_daily_closings` (`tenant_id`, `closing_date`, `location_id` nullable, `scope_key`, `currency_code`, sales/returns/net totals, `vat_breakdown` json, `payment_breakdown` json, `cash_summary` json, `note`, `actor_id`, `closed_at`, `timezone` nullable, `window_starts_at` nullable, `window_ends_at` nullable; a három utóbbi NULL-ja az átállás előtti, UTC-határú zárást jelöli).
- `pos_settings` (`tenant_id`, `key`, `value`; unique `tenant_id`+`key`). Az `is_manual` bit az eladás- és visszárú-tételen, a `manual_summary` JSON a zárásban (nullable).
- `pos_document_sequences` (`tenant_id`, `prefix`, `next_number`), egy tenanton belüli sorozat az eladási és módosító bizonylatokhoz.
- K3: `pos_devices`, `pos_offline_conflicts`; `pos_sales` és `pos_returns` új oszlopai: `client_uuid` (egyedi `tenant_id`+`client_uuid`), `device_id`, `device_sequence`, `device_completed_at`, `offline_flags` (JSON); `pos_sale_lines.unknown_sku`.

## Jogosultságok

- `pos.sales.view`, `pos.sales.sell`, `pos.returns.manage`, `pos.closings.manage` (Tulajdonos, Vezető, Pénztáros) és `pos.closings.view` (Tulajdonos, Vezető, Pénztáros, Könyvelő); K2: `pos.sales.manual-line` (Tulajdonos, Vezető, Pénztáros), `pos.sales.approve-manual-line` és `pos.settings.manage` (Tulajdonos, Vezető); K3: `pos.devices.manage` (Tulajdonos, Vezető; `pos.offline` flag mögött); a mátrix a `docs/permissions.md` `## pos` szakaszában.

## Nyitott feladatok

- A Cash saját UI-ja és a `CashBook::dailySummary` hívói (a Cash felület) a hívó időzónáját követik; a napi zárás a `CashBook::windowSummary`-t hívja. A Cash UI „mai nap”-ja a bérlői időzónára állítása a Cash modul feladata.
- A ReceiptData napi előnézete Budapest-naphoz kötött (NAV-szemantika); ha egy magyar bérlő más időzónát állít be, a napi zárás és a ReceiptData napja eltér (lásd „Napi zárás időzónája és átállás”).
- Opcionális, később: a régi (NULL ablakú) zárások tényleges ablakának feltöltése `Backfill` sorfeladattal; nem szükséges a működéshez.
- E-mailes nyugta, részleges/több fizetési mód egy eladáson belül.
- Árazás (Pricing) és akciók; most a nettó egységár kézi.
- Vevő keresése/lapozása nagy adathalmazon; a mostani keresés a Customers szerződés 20 találatáig megy.
- Offline PWA és eszköz-párosítás; a jelenlegi oldal online.
- Eladás és készpénzmozgás egy tranzakcióban (a visszárú már közös tranzakcióban fut a `CashBook::recordRefund`-on át).
