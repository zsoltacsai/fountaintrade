# ReceiptData – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/ReceiptData/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog ReceiptData`.

## 2.2.0

- Éles hitelesítők böngészős felülete (csak a Tulajdonosnak, mentés NAV-ellenőrzés után), bérlőnkénti éles jóváhagyás (`receiptdata_production_approvals`), a `receipt-data.enyugta-production` flag és a jóváhagyás védelme éles nyitott beküldés mellett; az éles végpont a jóváhagyást is kéri.
- A flag felhasználói hatókörű kikapcsolását az őr elutasítja (hu/en üzenet), és az éles eNyugta-döntés a flaget csak bérlői kontextusban értékeli, a felhasználói felülírás nem számít.

## 2.1.0

- A modul minden csomagban elérhető; az éles NAV-beküldés változatlanul ki van (új teszt igazolja).
- Az ÁFA-megfeleltetés mentése az átfedő, másik NAV-kezdőnapú sort lecseréli (tranzakcióban, zárolva), így az elírás javítása nem blokkolja végleg a napot; a mentés és a csere auditált.
- Új törlő útvonal és gomb a beállítások oldalon (`DELETE /app/receipt-data/settings/vat-mappings/{mapping}`), auditált, bérlőre szűrt.
- A százalékos nevű NAV-kategória (pl. „5%”) nem menthető olyan ÁFA-kulcshoz, amelynek mértéke eltér.
- A mentés és a törlés a bérlő sorát (`tenants`) zárolja elsőként, az ütközési hibákat (1020, 1062, 1205, 1213) legfeljebb háromszor újrapróbálja; párhuzamos mentésnél nincs 500-as hiba.
- A törlés ugyanazt a bérlő-zárolást és ütközés-újrapróbálást használja, mint a mentés.
- Futó (lejáratlan bérletű) beküldés mellett a nap környezetváltása blokkol (`submission_in_progress`); a futtató minden írása feltételes (`status = submitting`, egyező környezet és kísérletszám), így egy felülírt, elavult kísérlet eredménye eldobódik és naplózódik, nem írja át az időközben újrasorolt beküldést; a `create` előtti jelzőírás elmaradása esetén kérés nem megy.
- A környezetváltás akkor sem törli a bizonytalan kimenetelű (`outcome_uncertain`) beküldés nyomát, ha a bérlet lejárt: `submission_outcome_unreconciled`-del blokkol, amíg az egyeztetés meg nem történt; a sor létrehozása/frissítése ütközésnél (kulcsütközés, holtpont, zárolási időtúllépés) újrapróbálkozik.
- A beküldés és a beállítások útvonalai `entitlement:receipt-data` mögé kerültek; a `ReceiptDataSubmissions` szolgáltatás (`submit`, `retry`, `find`, `recent`), a futtató és a lejárt munkákat újraküldő parancs is ellenőriz (alapflag + `receipt-data` modul-jogosultság; kérő felhasználónál `invoicing.invoices.manage`): jogosultság nélkül `module_unavailable` blokkol, a lekérdezések üreset adnak, a futtató nem küld.
- A nyilvános `ReceiptDataSubmissions::submit` és `retry` kérő felhasználó nélkül (`null`) elutasít (`AuthorizationException`); a CLI/rendszer hívások külön, névvel jelölt belső úton mennek (`ReceiptSubmissionService::submitAsSystem`, `retryAsSystem`; csak a flag és a modul-jogosultság számít), amelyet a szerződés nem tartalmaz, így a HTTP réteg nem éri el. Az `ft:receipt-data:submit` ezt használja.
- A beküldés életútja auditált (`receipt_data.submission.*`), az újrasorolás megőrzi a korábbi kérésazonosítót és hibakódot az auditban; a végállapotú hibáról a tulajdonosok értesítést kapnak; 5xx válasz ismeretlen hibakóddal újrapróbálható (nem elutasítás).
- Új auditált üzemeltetői parancs az ütközéses (`conflict`) nap feloldására: `ft:receipt-data:resolve-conflict <tenant> <nap> [--nav-id=]` (újraegyeztetés a NAV-val vagy lezárás ellenőrzött NAV-azonosítóval).
- Az `--open-day` engedély éles környezetben nem érvényes: a mai nap éles beküldése mindig `day_not_closed` blokkolót kap (szolgáltatás szinten, a parancsra és a kézi újrapróbálásra is).
- A riport a készítésekor érvényes NAV-környezetet hordozza (`ReceiptDataReport::$environment`), a mentés ezt tárolja és a zár alatt ellenőrzi: ha közben megváltozott (pl. élesre váltott a flag), `environment_changed` blokkol, nyitott napi payload nem kerülhet éles sorba.
- A `SubmitReceiptData` sorfeladat `timeout`-ja 150 s; a lejárt bérletű `submitting` sor kimerített kísérletszámnál `failed` (`attempts_exhausted`) lesz, nem foglalódik újra.
- Az értesítés, a magyar-bérlő kapu, a kerekítés-szétosztás, a NAV-lista oldalkorlát, az újraegyeztetés elutasítás után, az átirányítás tiltása, a keresések memoizálása és a határidő-riasztás újrapróbálása javítva (A1–A5, A7, A9).
- Új `needs_correction` beküldési állapot és napi összevetés (`ft:receipt-data:verify-submitted-days`, ütemezve): ha a NAV által befogadott nap tárolt adata eltér a mostani POS-adattól, a nap `needs_correction` állapotba kerül, auditált és a tulajdonosok értesítést kapnak; az adat visszaállásakor a nap visszaáll `submitted`-re. Az új állapotú nap újrabeküldése blokkolt, a határidő-figyelő befogadottnak számítja.
- A bérlő törlésekor az éles NAV technikai felhasználó, az ÁFA-megfeleltetések és a határidő-riasztások törlődnek (`ReceiptDataTenantData` eraser), a beküldések számviteli megőrzés alatt maradnak; a megőrzési idő végén a `ReceiptDataDataPurger` mindent töröl.
- Új auditált parancs: `ft:receipt-data:revoke-production-credentials <tenant>`.
- Új teszt: minden `receipt_data_*` `tenant_id`-s tábla törlési döntést követel.

## 2.0.0

- A kerekítés forrása a POS `roundingTotal` mezője (a fizetési módból származtatott `CashRounding` megszűnt); az offline eszközsorozat (`FT-D01-000017`) sorszáma egy sorozatként befogadott.
- A `SubmitReceiptData` feladat az `invoicing` soron fut (`QueueName::Invoicing`).

- **Éles NAV eNyugta előkészítése (alapból kikapcsolva):** `NavReceiptEndpoint` az éles hosttal bővítve (`receipt-if.enyugta.nav.gov.hu`), de csak a `RECEIPT_DATA_PRODUCTION_ENABLED` környezeti kapcsoló és az új `receipt-data.enyugta-production` flag együtt nyitja; környezetenként külön host-ellenőrzés; a beküldés sora környezetet kap (`receipt_data_submissions.environment`, bővítő migráció); külön, titkosított éles hitelesítő (`receipt_data_production_credentials`, `ft:receipt-data:production-credentials`), a sandbox hitelesítő éles kérésben nem használható.
- **Készpénz-kerekítés:** a napi összesítő a ténylegesen fizetett bruttót viszi (készpénznél 5 forintra kerekítve, kártyánál nem; `CashRounding`); a kerekítési különbözet a bizonylat legnagyobb kategóriájába kerül; az előnézet új additív mezői: `*_rounding_minor`, `*_settled_minor`, `totalRoundingMinor`, `totalSettledMinor`. Felülírja a 2026-12-06-i „a bizonylat bruttója” döntést.
- **Fail-closed POS-kerekítés:** éles beküldés `pos_cash_rounding_missing` blokkolóval megáll, amíg a `RECEIPT_DATA_POS_CASH_ROUNDING_READY` nincs `true`-ra állítva; új `ft:receipt-data:production-readiness` parancs (NAV-hívás nélkül).
- **Keményítés:** a beküldés környezete csak mindkét éles kapcsolóval `production` (a flag önmagában sandbox marad, a readiness parancs figyelmeztet); a NAV-kérések `withoutRedirecting()`-gel mennek; a határidő-figyelő bérlőnként elkülönített hibakezelésű (a parancs hiba esetén nem nulla kóddal tér vissza), az értesítés a címzett nyelvén készül (tartalék: a bérlő nyelve).
- **Beküldési határidő:** `ft:receipt-data:check-deadlines` (naponta 08:00), a tárgynap + 3 naptári napos határidőre riaszt (tulajdonosi értesítés, audit, napló); új tábla: `receipt_data_deadline_alerts`.
- Új dokumentum: `docs/modules/ReceiptData/production-checklist.md` (éles bekapcsolás ellenőrzőlistája, nyitott könyvelői kérdések).
- A valódi NAV sandbox-próba eredménye rögzítve (`docs/modules/ReceiptData/details.md`): a `total` tűrése 0, a nullás kategóriasor, az `FT-000001` és az `A/2026/000001` sorszám elfogadott, ismeretlen kategória `EPGP0017`, a `requestId` UUID.
- Javítások a sandbox-beküldésben: a `/receipt/list` `totalAmount` összege lebegőpont nélkül, szigorúan egész összegként hasonlítódik; a `create` és a `list` csak a kapcsolati és HTTP-kliens kivételeket kezeli ismeretlen kimenetelként, a programhiba továbbmegy; a foglalási bérlet 300 másodperc; a kézi újrapróbálás megőrzi az `--open-day` engedélyt (új `allow_open_day` oszlop, bővítő migráció); a beállítási oldal újabb NAV hibakódokat fordít (`EPGP0010`, `EPGP9000`, `http_404`, `http_503`, `request_failed`, `list_unavailable`).
- NAV eNyugta nyugtaadat-beküldés a sandboxba (`receipt-data.enyugta-submission` flag, alapból ki): napi adatszolgáltatás (`BuildReceiptDataReport`: NAV-kategória szerinti összevonás, `N.00` összegek, pontos `total`, kezdő sorszám), idempotens `receipt_data_submissions` sor naponként, sorfeladat (`SubmitReceiptData`) atomi foglalással, korlátozott újrapróbálás, ismeretlen kimenetel után `/receipt/list` egyeztetés, állapotkövetés a felületen, `Contracts\ReceiptDataSubmissions`; kimenő hívás csak a sandbox hosztra (`NavReceiptEndpoint`).
- Új parancsok: `ft:receipt-data:submit` (kézi sandbox-próba, `--dry-run`, `--open-day`) és `ft:receipt-data:process-due` (5 percenként). A napi előnézet `receipt_serial_mapping` / `modifying_document_serials` jelzése a tényleges POS-sorszámokból számolódik, a mindig jelzett `issuing_software_registration` megszűnt.
- Döntések: a bruttó a bizonylat értéke (nem a 5 forintra kerekített fizetés), a `total` tűrése 0, az ÁFA-t a beküldés nem számolja újra (`docs/modules/ReceiptData/details.md`).
- A NAV hitelesítő adatainak mentése (egyetlen útja a NAV Incoming űrlap az Invoicing hitelesítőadat-tárán át) auditált; a ReceiptData csak olvassa az adatokat, a kódja nem változott.
- A napi előnézet kategóriánként és összesen nettó / ÁFA / bruttó bontást ad (eladások, módosító bizonylatok és összes külön), egész számú összegzéssel, újrakerekítés nélkül; az ellentmondó tárolt összegeket `amount_inconsistency` blokkoló jelzi. A bontás hu/en formázva jelenik meg.
- Az eNyugta `/auth/token` kérés `auth:taxNumber` értéke a tárolt adószám első 8 számjegye (`NavTaxpayerId`, közös a `vat-category/list` és az `issuing-software/*` hívásokkal); a formázott adószám (`12345678-1-42`) már nem ad NAV 400 `EPGP9001` hibát.
- A beállítási oldal a mentett NAV ÁFA-megfeleltetéseket NAV-hívás nélkül, az adatbázisból listázza; a referenciaadat-lekérés csak a szerkeszthető katalógust frissíti.
- A napi előnézet összegei szerveroldalon, az aktív nyelven formázottak (`Money::format`), ezres tagolással.

- Az eNyugta `/auth/token` kérésben a `requestVersion` és a `headerVersion` a NAV sémája szerint az `auth:` névtérbe került (korábban `srv:`), ezért a NAV sandbox már nem utasítja el `INVALID_REQUEST` hibával.
- Az összes útvonal a `receipt-data.enyugta` feature flag mögött van (kikapcsolva 404), az Invoicing oldal hivatkozása is; a NAV sandboxot hívó négy POST útvonal `throttle:nav-sandbox` mögött fut.
- Az ÁFA-kulcs feloldása és a NAV-megfeleltetés keresése a Budapest szerinti naptári napot használja; a napi előnézet időszak-határai a tárolt (alkalmazás időzónájú) időpontokhoz igazodnak.
- Bérlői, érvényességi idővel tárolt NAV ÁFA-kategória-megfeleltetés készült; a választott kategóriát mentéskor friss NAV sandbox katalógusból ellenőrzi, és az előnézet jelzi a hiányzó megfeleltetést vagy régi POS-sor ÁFA-azonosítóját. Beküldés továbbra sincs engedélyezve.
- NAV eNyugta 1.2 sandbox VAT-katalógus és kiállítószoftver listázás/regisztráció készült; a nyugtaadat-beküldés továbbra sincs engedélyezve.
- Külön NAV eNyugta modul és HU-only beállítási útvonal készült.
- A technikai NAV sandbox hitelesítés csak tokent kér, nyugtaadatot nem küld.
- Dátumra szűrhető HUF napi POS összesítő előnézet készült, a NAV beküldést blokkoló hiányok megjelenítésével.
- A NAV VAT-kategória, nyugtasorszám, módosító bizonylat és szoftverregisztráció megfeleltetése még hiányzik; M2M beküldés nincs engedélyezve.
