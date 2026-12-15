# Pos modul – Kassza és offline PWA: szeletterv és szabályok

Állapot: 2026-12-08 (K0–K9 kész; a K3 és K4 részletei: [`details.md`](details.md) „Offline: eszközök és szinkron-API” és „Kassza terminál (PWA, K4)”). A terv 16. pontjának 4. („eladás online”) és 6. („Kassza offline”) szakasza, valamint a 19. pont „Kassza és bolt” táblája. A terv a `docs/ARCHITEKTURA.md`-re hivatkozik, de **az a fájl a tárban nincs** (a központi napló is jelzi); az offline szabályok innentől **ez a fájl** a mérvadó. A modul rövid szabályai: [`modules/Pos/AGENTS.md`](../../../modules/Pos/AGENTS.md); részletek: [`details.md`](details.md); napló: [`handoff-log.md`](handoff-log.md).

## 1. Kiindulás (a repó 2026-12-07-i állapota, `1e5aba5`)

| Terv-pont | Állapot a `main`-en |
|---|---|
| Online kassza (`/app/pos`): katalógus- és kézi tételes eladás, készpénz/kártya, visszajáró | kész (`Checkout`) |
| Nyugta: nyomtatási nézet, titkos tokenes nyilvános nyugta, QR | kész |
| Visszárú (részleges) és teljes sztornó, készlet- és kassza-visszavezetés | kész |
| Napi zárás (ÁFA- és fizetésimód-bontás, bérlői időzóna, mentett ablak) | kész |
| Cash: pénztár, kassza nyitás/zárás, pénzmozgás, POS-eladás → mozgás | kész |
| Tranzakciós bizonylatsorszám (`FT-000001`, bérlőnként egy sorozat) | kész |
| **Készpénz 5/0 Ft kerekítés** (`roundingTotal`) | **hiányzik** (a ReceiptData éles bekapcsolásának kötelező előfeltétele) |
| **Kézi tétel**: jogosultság, vezetői jóváhagyás, külön csoport a riportban | részben: sor leírással van, jogosultság, jelölés, riport-csoport és jóváhagyás nincs |
| **Kassza beállítások** (Beállítások → Kassza), csilingelés `pos.sale_sound.enabled` | **hiányzik** (nincs modulbeállítás-tár a Core-ban) |
| **Offline PWA**: manifest, service worker, helyi sor, szinkron | **hiányzik** |
| **Eszköz-párosítás**, eszközönkénti nyugtaszám, 12 órás korlát, ütközés-szabályok | **hiányzik** |
| **Vevőkijelző** (`POS.CustomerDisplay`) | **hiányzik** |
| **E-mailes digitális nyugta** | **hiányzik** (QR/nyilvános nyugta kész) |
| **Mobil leltár kamerával** (`Inventory.MobileCount`) | **hiányzik** |

Nem része a munkának (tulajdonosi döntés vagy a terv szerint más modulé): éles NAV-hívás; bankkártya-terminál (`Payments.*`); e-pénztárgép és fiskalizáció (a Vendolum nem e-pénztárgép, 2026-12-07); Loyalty, Discounts, ExchangeRates modul (devizás készpénz, pont, kupon, utalvány); NTAK; a ReceiptData `RECEIPT_DATA_POS_CASH_ROUNDING_READY` flagjének élesre állítása (tulajdonosi lépés).

## 2. Szeletek (egy szelet = egy PR, sorban)

| Szelet | Tartalom | Függ |
|---|---|---|
| K0 | szeletterv, offline szabályok (ez a fájl), `ft-pos-offline` skill | – |
| K1 | készpénz-kerekítés: `CashRounding`, `rounding_total` (eladás, visszárú), `SaleData`/`SaleReturnData::roundingTotal`, kerekített készpénz a kasszában és a zárásban, nyugtasor, felület | – |
| K2 | kassza beállítások (`pos_settings`), kézi tétel: `pos.sales.manual-line` jog, vezetői jóváhagyás beállítás, `is_manual` jelölés, külön csoport a zárásban, audit | – |
| K3 (kész) | eszközök és szinkron-API: `pos_devices`, párosítás, eszköz-token, `/api/v1/pos`, UUID-idempotencia, eszközönkénti nyugtaszám, 12 órás korlát, ütközésszabályok, `pos_offline_conflicts`, Inventory `allowNegative` (additív), flag `pos.offline` | K1 |
| K4 (kész) | PWA: külön Vue 3 belépő (`/pos-terminal`), manifest, service worker, IndexedDB sor, offline eladás és visszárú, szinkron-állapot, 12 órás zár a kliensen, csilingelés | K3 |
| K5 (kész) | ütközéskezelő felület (Vezető: elfogad / elvet), eszközkezelő felület | K3 |
| K6 (kész) | vevőkijelző: második képernyő (`BroadcastChannel`) és tablet (párosított, szerveren át) | K4 |
| K7 (kész) | e-mailes digitális nyugta | K3 |
| K8 (kész) | mobil leltár kamerával (PWA-oldal, offline, szinkron után leltárba) | K3 |
| K9 (kész) | ReceiptData átáll a POS `roundingTotal`-jára; lefedettségi tábla | K1, #111 |

A K1 és a K2 egymástól független (párhuzamos ágon mehet), a K3-tól a függőség szerint sorban.

## 3. Offline szabályok

### 3.1 Eszköz és hitelesítés

- Az eszközt a Tulajdonos/Vezető (`pos.devices.manage`) veszi fel egy telephelyhez, és egyszer használatos, 15 percig érvényes **párosítókódot** kap (8 karakter, kétértelmű jelek nélkül). A PWA a kóddal hív (`POST /api/v1/pos/pair`), válaszul **eszköz-tokent** kap (64 hex karakter, csak hash-e tárolt). A token egyetlen bérlőhöz, telephelyhez és eszközhöz kötött, az eszközkezelőben visszavonható; visszavont vagy ismeretlen tokenre 401.
- A token **csak** a `/api/v1/pos/*` végpontokra jó, a webes munkamenetre nem. Az API nevesített rate limiterek mögött fut, a limitek az üzemi értékekkel; a kódpróbálkozás külön szigorú limitet kap.
- Az eladás felelőse (`actor_id`) az eszközt párosító felhasználó; a PIN-es pénztárosváltás későbbi bővítés (nyitott feladat).

### 3.2 Azonosítók és idempotencia

- Minden offline eladás és visszárú a kliensen generált **UUID**-t (`client_uuid`) kap. A szerveren a `(tenant_id, client_uuid)` egyedi: az ismételt küldés **nem hoz létre újat**, hanem a már mentett eredményt adja vissza (`200`, az első mentés `201`). A hálózati megszakadás utáni újraküldés ezért mindig biztonságos.
- A `receipt_token` a kliensen készül (32 bájt `crypto.getRandomValues`, 64 hex), hogy az offline kinyomtatott QR a szinkron után működjön; a szerver a formátumot ellenőrzi, ütközésnél az eladás ütközés-sorba kerül (`token_collision`).
- A kliens által küldött `tenant_id`-t a szerver nem fogadja el; a bérlő és a telephely a tokenből jön.

### 3.3 Eszközönkénti nyugtaszám

- Online (`/app/pos`) eladás: marad a bérlői `FT-000001` sorozat.
- A PWA minden eladása és módosító bizonylata eszközönkénti sorozatból kap számot: `FT-D<eszköz sorszáma legalább 2 jegyen>-<folyamatos szám 6 jegyen>` (pl. `FT-D01-000017`). Az eszköz sorszáma bérlőnként 1-től folyamatos (`pos_devices.device_number`, egyedi). A számláló a kliensen él (IndexedDB), az eladással **egy tranzakcióban** lép; offline is lyukmentes.
- A szerver ellenőrzi: `(tenant_id, receipt_number)` egyedi; ugyanaz a szám más `client_uuid`-dal ütközés (`receipt_number_conflict`). Ha a beérkező szám nem az eszköz legutóbbi száma + 1, az eladás **elfogadott**, de `sequence_gap` jelölést kap (a nyugta a vevőnél már ott van), és a Vezető felületén látszik.
- A ReceiptData (K9) az `FT-D01-…` sorozatot egy sorozatként befogadja; a napon belül több sorozat (online és eszköz, vagy két eszköz) még `receipt_serial_mapping` blokkolót ad (nyitott feladat: több sorszámtartományos napi beküldés).

### 3.4 12 órás korlát

- A korlát **a szerverrel való utolsó sikeres érintkezés óta eltelt idő**, nem a sor kora. Az érintkezés: bármely sikeres `/api/v1/pos` válasz (szinkron, `ping`, katalógus).
- Kliens: az utolsó érintkezés ideje a szerver órájával együtt tárolt (`serverTime`, `deviceTime`); ha `eszközidő − (utolsó érintkezés eszközideje) > 12 óra`, vagy az óra visszaugrott az utolsó érintkezés elé, a **pénztár zárolódik** (új eladás nem indítható), a sor szinkronja viszont tovább megy. Újracsatlakozás és sikeres `ping` után a zár feloldódik.
- Szerver (K3, pontosítva): az eszköz kérései **munkamenetet** alkotnak; 5 percnél nagyobb szünet után a következő kérés új munkamenetet nyit (`session_anchor_at` = az előző utolsó érintkezés, `session_started_at` = most), így a sor szinkronja közben a kérések nem tolják el a horgonyt. Egy beérkező eladás akkor elfogadott, ha `device_completed_at ≥ session_started_at − 5 perc` (kapcsolat alatt készült) vagy `device_completed_at ≤ session_anchor_at + 12 óra`, és `device_completed_at ≤ szerveridő + 5 perc`. Egy `session_anchor_at − 12 óránál` korábbi eszközidő `clock_in_past`. Egyébként ütközés-sor: `offline_window_exceeded`, `clock_in_future` illetve `clock_in_past` (a visszárúra is). A tartalom **sosem vész el**: a Vezető elfogadhatja (a korlát felülbírálásával, naplózva) vagy elvetheti.
- A 12 óra konstans (`config/`-ból nem állítható bérlőnként); a tesztek `Carbon::setTestNow`-val vizsgálják.

### 3.5 Ütközés-szabályok (szinkronkor)

A sor **eszközönként szigorúan FIFO** (`device_sequence` szerint); az ütközés nem állítja meg a sort, csak az átmeneti (hálózati/5xx) hiba.

| Helyzet | Döntés |
|---|---|
| Nincs elég készlet | az eladás **megmarad** (a termék fizikailag elment): a készletmozgás negatív készletet is rögzíthet (`allowNegative`), a sor `negative_stock` jelölést kap |
| Ismeretlen, törölt vagy inaktív termék (SKU) | az eladás megmarad, a sor `product_id = null`, a leírás megmarad, `product_unknown` jelölés |
| Ár eltér a katalógustól | a **vevő által fizetett ár nyer** (a kliens küldte); nincs ütközés |
| ÁFA-kulcs | a kulcsot az **eszköz eladási napján** érvényes törzsből oldjuk fel; ismeretlen kulcskód: ütközés-sor `unknown_vat_rate` |
| Inaktív vagy idegen telephely | ütközés-sor `invalid_location` |
| A nap már le van zárva | az eladás ütközés-sorba kerül `closed_day`; elfogadáskor a `completed_at` a következő nyitott pillanat (a szerveridő, vagy ha az is lezárt ablakba esne, az ablak vége; a lezárt nap nem módosul), a `device_completed_at` megmarad |
| Elutasított készletmozgás vagy telephely (archivált termék, inaktív telephely, túlcsordulás) | az eladás vagy visszáru ütközés-sorba kerül (`invalid_sale` / `invalid_return`, `detail = stock_rejected`), a válasz 202, nem 500; a sor nem akad el |
| A bérlő felfüggesztett, csak olvasható módú, a POS modul nincs jogosultságban | az eszköz-API 503 (`tenant_suspended`, `billing_read_only` csak írásra, `module_not_entitled`); a kliens 5xx-re megáll, és a sor érintetlen marad, a helyreállás után újraküldi |
| A párosító felhasználó tagsága megszűnt vagy elveszítette az eladási jogot | az eszköz-API 401 (`device_not_permitted`); újra kell párosítani |
| Nincs nyitott kassza (készpénzes eladás) | az eladás megmarad, a `cash_not_recorded` jelölés; a mozgást a Vezető pótolja |
| Visszárú: az eladás a szerveren még nincs meg | a sor FIFO-ban az eladás után jön; a visszárú az eladásra `sale_client_uuid`-dal hivatkozik; ismeretlen hivatkozás: ütközés-sor `unknown_sale` |
| Visszárú többlet-mennyiség / dupla sztornó | ütközés-sor `invalid_return` |
| Érvénytelen kérés (séma, összeg) | `422`, nem kerül ütközés-sorba, ha a hiba a kérés formájában van; az üzleti tartalom hibája (pl. összeg-eltérés) ütközés |

Az ütközés-sor (`pos_offline_conflicts`) a teljes kérést (token és titok nélkül) és az okot őrzi; csak a Vezető és a Tulajdonos látja. Az elfogadás ugyanazt a `Checkout` útvonalat futtatja a korlátok felülbírálásával; minden döntés naplózott.

### 3.6 Offline kapcsolódó szabályok

- **Offline visszárú:** csak az adott eszközön, a helyi sorban lévő (még nem szinkronizált), vagy az eszköz által a legutóbbi szinkron óta ismert eladásra. Idegen eszköz eladására offline visszárú nincs (a Vezető online végzi).
- **Katalógus:** a PWA a termékeket, ÁFA-kulcsokat és a telephely adatait induláskor és minden érintkezéskor frissíti (`/api/v1/pos/catalog`, verziózott `updated_after`; a végpont és a hozzá szükséges Catalog-szerződésbővítés `ProductCatalog::changedSince` a K4-ben kész); a service worker a shellt és az eszközöket gyorsítótárazza.
- **Kártyás fizetés:** terminál nincs; a kártyás eladás kézi rögzítés (a terv szerint).
- **Csilingelés:** a hang a PWA-ban tárolt fájl, offline is szól; a bérlői beállítás (`pos.sale_sound.enabled`) és a `pos.sale-sound` flag együtt dönt.
- **Vevőkijelző:** ugyanazon az eszközön `BroadcastChannel`, külön tableten a szerveren át (párosítókóddal), a tabletes mód csak online működik.

## 4. Flagek (alapból kikapcsolva)

`pos.offline` (K3–K5, K7–K8 belépési pontjai), `pos.customer-display` (K6), `pos.receipt-email` (K7), `pos.mobile-count` (K8), `pos.sale-sound` (K2/K4). A flag kikapcsolva: az útvonal 404, a menüpont nincs. A kerekítés (K1) és a kézi tétel szabályai (K2) nem flaggelt, a kerekítés a magyar HUF készpénzes eladásra törvényi követelmény; a ReceiptData éles beküldése külön, fail-closed flag mögött marad.

## 5. Lefedettségi tábla (K9, 2026-12-08)

Az állapot a helyi kódra és tesztekre vonatkozik; a böngészős, eszközös és élő levélküldéses próba sehol nem történt meg (lásd a „Nincs kipróbálva” oszlopot). PR-számok: K1 #115, K2 #121, K3 #139, K4 #151, K5 #155, K6 #157, K7 #161, K9 #163; a K8 ez a PR.

| Tétel | Állapot | PR | Nincs kipróbálva |
|---|---|---|---|
| Készpénz 5/0 Ft kerekítés (`roundingTotal`, eladás, visszárú, zárás) | kész | K1 (#115) | éles bizonylaton |
| Kassza beállítások, kézi tétel, jóváhagyás, külön riportcsoport | kész | K2 (#121) | – |
| Eszköz-párosítás, eszköz-token, `/api/v1/pos`, UUID-idempotencia, eszközönkénti nyugtaszám, 12 órás korlát, ütközés-sor | kész | K3 (#139) | valódi hálózatkimaradás |
| Offline PWA: manifest, service worker, IndexedDB sor, offline eladás és visszárú, szinkron, csilingelés | kész | K4 (#151) | telepítés, SW életciklus, IndexedDB, nyomtatás, hang böngészőben |
| Eszközkezelő és ütközéskezelő felület | kész | K5 (#155) | böngészős próba |
| Vevőkijelző (második képernyő és párosított tablet) | kész | K6 (#157) | `BroadcastChannel` két ablakban, tablet |
| E-mailes digitális nyugta (online és offline) | kész | K7 (#161) | valódi SMTP-küldés |
| Mobil leltár kamerával | kész | K8 | kamera és `BarcodeDetector` valódi eszközön |
| ReceiptData a POS `roundingTotal`-jára, eszközsorozat sorszáma | kész | K9 (#163) | éles NAV-hívás (nem része a munkának) |
| Több sorszámtartományos napi beküldés (online és eszköz sorozat együtt) | **nyitott** | – | – |
| PIN-es pénztáros váltás eszközön, offline szabad szövegű kézi tétel és vevőválasztás | **nyitott** | – | – |
| `RECEIPT_DATA_POS_CASH_ROUNDING_READY` élesre állítása | tulajdonosi lépés | – | – |
| Bankkártya-terminál, e-pénztárgép, Loyalty, Discounts, ExchangeRates, NTAK | nem része a munkának | – | – |

## Katalógus-kurzor (resume)

A katalógus-lekérés utolsó oldala `resume` mezőt ad (`updated_after`, `after_id`). A kliens az utolsó oldal után ezt tárolja a következő delta-kurzornak: ha az utolsó termék legalább 120 másodperce módosult, `(updated_at, id)`, különben `(most − 120 s, id nélkül)`. Így az olvasás pillanatában azonos másodpercben, de nagyobb azonosítóval módosuló termék a következő körben is megjön; az újraolvasott sort a kliens azonosító szerint felülírja. A régi kurzor (`next`) a lapozáshoz változatlan.
