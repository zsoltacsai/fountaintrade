# Az éles NAV-adatszolgáltatás bekapcsolásának terve (TD31)

Állapot: 2026-12-18 (OI20). **Ez a dokumentum csak leírás.** Az éles NAV (`api.onlineszamla.nav.gov.hu`) ebben a szeletben nem kapcsolódik be, kód vagy konfiguráció nem változik, és a rendszer ma **egyetlen éles NAV-hívást sem végez**. A bekapcsolás a Tulajdonos bérlőnkénti, írásos jóváhagyásához kötött (TD31), és nem fejlesztői feladat. A terv a következő két dokumentumra épül: a saját számlázó futtatókönyve ([`own-invoicer-runbook.md`](own-invoicer-runbook.md)) és a mérési eredmények ([`own-invoicer-load-test.md`](own-invoicer-load-test.md)); a döntések forrása: [`../modules/Invoicing/own-invoicer/owner-decisions.md`](../modules/Invoicing/own-invoicer/owner-decisions.md).

Ami **nincs kipróbálva** (és nem is lehet a NAV tesztkörnyezetén): bármelyik éles lépés. Minden lépés mellett jelöljük, mi igazolt helyben (hamis NAV, PHPUnit) vagy a NAV tesztkörnyezetén (OI11), és mi nem.

## 1. A mai zárak

Az éles hoszt négy, egymástól független zár mögött van; **mindnek nyitva kell lennie**, hogy egy bérlő számlája éles NAV-ra menjen:

| # | Zár | Hol | Alapérték | Mit igazol a kód |
|---|---|---|---|---|
| Z1 | hoszt-őr | `NavEndpoint::for()` (`modules/InvoicingHu`) | az éles hoszt hívása kivételt dob, ha a Z2 kapcsoló nem `true` | PHPUnit (`NavClientTest`, `NavEndpoint`-tesztek): az éles kérés a kapcsoló nélkül nem indul el |
| Z2 | platformkapcsoló | `INVOICING_HU_NAV_PRODUCTION_ENABLED` (`app.env`, a `compose.prod.yaml`-ban alapból `false`) → `invoicing-hu.nav.production_enabled` | KI | az `ft:preflight` `invoicing-nav-production-consistency` sora: `OK`, ha a Z2 és a Z3 is KI; `WARN`, ha bármelyik BE; `FAIL`, ha a Z2 BE és a szoftverazonosító hibás vagy helyőrző |
| Z3 | bérlői flag | `invoicing-hu.nav-production` (`ft:flag:enable`) | KI | a `NavReportingEnvironment::for()` csak akkor ad éles környezetet, ha a Z2 és a Z3 is BE; egyébként a bérlő a **teszt** hosztra jelent |
| Z4 | a bérlő éles kulcsai | a „NAV-kulcsok” oldal (`/app/invoicing/hu/nav-keys`), környezet: Éles | nincsenek | a mentés csak sikeres `tokenExchange` után aktív; a környezet a Z2 **és a Z5 jóváhagyás** nélkül nem választható |
| Z5 | a Tulajdonos bérlőnkénti éles jóváhagyása (TD31) | a „NAV-kulcsok” oldal „Éles használat jóváhagyása” szakasza (`invoicinghu_nav_production_approvals`) | nincs jóváhagyás | a `NavReportingEnvironment::for()` csak jóváhagyással ad éles környezetet; a jóváhagyás `invoicing.nav-credentials.manage` jogosultsággal (Tulajdonos), kétfaktoros belépéssel, jelszóval és a cég adószámának vagy pontos nevének beírásával rögzül; audit: `invoicing-hu.nav-production.approved` / `.revoked`; **visszavonása megtagadva, amíg éles nyitott tranzakció vagy beküldési sor van** (PHPUnit; éles hoszton nincs kipróbálva) |

Két további, nem NAV-specifikus kapu is kell a számla kiállításához: `INVOICING_OWN_ISSUANCE_ENABLED=true` és a bérlői aktiválás (`invoicing-own.provider` flag, nyilatkozatok, számlatömb), valamint a bérlő flagje: `invoicing-hu.nav-reporting`.

**Figyelem (a kód alapján, nincs kipróbálva éles hoszton):** a Z2 platformkapcsoló bekapcsolása **önmagában** már **nem** nyitja meg az „Éles” környezet választását: ahhoz a bérlő Tulajdonosának a Z5 jóváhagyása is kell (a jóváhagyás maga csak bekapcsolt Z2-vel adható). A jóváhagyott bérlő mentheti és igazolhatja az éles kulcsait (`tokenExchange`-próba), de számlát csak a Z3 flaggal is rendelkező bérlő küld éles hosztra. A Z3-at ezért **csak bérlői hatókörben** szabad bekapcsolni (`--tenant=<id>`), platformhatókörben soha; az `ft:preflight` a platformflaget `WARN`-ként jelzi.

**eNyugta (ReceiptData), azonos elv:** az éles eNyugta-hoszt a `RECEIPT_DATA_PRODUCTION_ENABLED` kapcsolón és a `receipt-data.enyugta-production` flagen túl a bérlő Tulajdonosának jóváhagyását (`receipt_data_production_approvals`) is kéri; az éles hitelesítők a felületen csak jóváhagyás után, sikeres NAV-ellenőrzéssel mentődnek, és a flag, illetve a jóváhagyás nem kapcsolható ki éles nyitott beküldés mellett. Részletek: [`../modules/ReceiptData/details.md`](../modules/ReceiptData/details.md) „Éles hitelesítők felülete”. A mai alapérték itt is KI, a bekapcsolás tulajdonosi döntés.

## 2. Kapuk: mikor kérhető a jóváhagyás

A jóváhagyás kérése csak akkor indulhat, ha az alábbi táblázat minden sora teljesült. Állapot: 2026-12-18.

| # | Kapu | Állapot | Bizonyíték / teendő | Felelős |
|---|---|---|---|---|
| K1 | **Jogi megerősítések (D5):** TD13 (a 24 órás tiltás és a 48 órás bejelentés jogi megítélése), TD14 (számlázó program értékesítése: nyilvántartás, dokumentáció), TD15 (elektronikus számla: beleegyezés), TD29 és TD30 (megőrzés, felelősség az ÁSZF-ben), az ügyféladat-kezelés (adatfeldolgozói szerződés, alfeldolgozók) | **nyitott** | írásos jogi vélemény, a [`owner-decisions.md`](../modules/Invoicing/own-invoicer/owner-decisions.md) pontjai „megerősítve” állapotra | Tulajdonos, jogász |
| K2 | **Könyvelői megerősítések (D6):** TD9 (sorszámozás), TD16 (az `electronicInvoiceHash` hatása), TD19 (ellenőrzési export formátuma), TD21 (kötelező szövegek: alanyi adómentesség stb.), TD18 (árfolyam, forintos ÁFA, csak ha külföldi pénznem is kell: az első kör HUF) | **nyitott** | írásos könyvelői vélemény | Tulajdonos, könyvelő |
| K3 | **NAV tesztkörnyezeti mérés** (design 13. pont) | **kész** a M0, M3, M10, M11 kivételével | a táblázat eredményoszlopa; a nem mért pontok: a specifikáció olvasása (M0), magánszemély vevő (M3), forgalomkorlát (M10), hitelesítési hibakódok (M11, külön próbafiókkal) | – |
| K4 | **Terhelési és egyidejűségi mérés** (OI20) | **kész** (laptop, nem VPS) | [`own-invoicer-load-test.md`](own-invoicer-load-test.md); a VPS-en megismétlendő (K9) | – |
| K5 | **Futtatókönyv** (OI19) | **kész**, a kézi NAV-lépések kipróbálatlanok | [`own-invoicer-runbook.md`](own-invoicer-runbook.md); a szimulált kimaradás, felfüggesztés és sorszám-hiba elhárítása a VPS-en gyakorolandó | Üzemeltető |
| K6 | **Valódi visszaállítási próba (D17)** és az S3 Object Lock próba | **nyitott** | a `backup-restore-runbook.md` szerinti próba a valódi gépen, jegyzőkönyvvel | Üzemeltető |
| K7 | **`ft:preflight --strict` zöld** a gépen, az `invoicing-*` sorokkal | **nyitott** | a kimenet a jegyzőkönyvben; minden `WARN` mögött dátumozott döntés | Üzemeltető |
| K8 | **Szoftverazonosító és regisztráció (TD12):** a `NAV_SOFTWARE_ID` (`VENDOLUM-INV-00001`) a bérlő NAV-regisztrációjában szereplő szoftveradattal egyezik; a `contact@vendolum.com` postafiókot olvassák | **részben**: az azonosító él, a postafiók olvasása megerősítendő | a NAV éles regisztrációs felületének adatai (külső lépés) | Tulajdonos |
| K9 | **Megfigyelés élesben:** az `ft-monitor` `invoicing` ellenőrzése, a `/health/metrics` `invoicing` kulcsa és az admin nézet (`/admin/invoicing`) a VPS-en működik | **nyitott** (helyben kipróbálva) | a [`monitoring.md`](../monitoring.md) 8. pontjának „Nincs kipróbálva” sorai | Üzemeltető |
| K10 | **Mentés frissessége** a kiadás előtt (`ft-backup full`, a binlog-feltöltés friss) | a kiadás napján | [`go-live-runbook.md`](go-live-runbook.md) | Üzemeltető |
| K11 | **A Tulajdonos írásos jóváhagyása bérlőnként** (TD31) | **nyitott** | jegyzőkönyv a [`go-live-runbook.md`](go-live-runbook.md) „Jegyzőkönyv” részében: bérlő azonosítója, dátum, a K1–K10 hivatkozásai, a visszalépés felelőse | Tulajdonos |

## 3. A bekapcsolás lépései (első bérlő: a Tulajdonos saját cége, TD3)

A parancsok az éles gépen futnak; `<artisan>` = `docker compose -p fountaintrade -f compose.prod.yaml --env-file /etc/fountaintrade/app.env exec -T app-<szín> php artisan` ([`routine.md`](routine.md)). **Ezek közül egyik sem fut le a szeletben.**

1. **Rögzítés és mentés.** Jegyzőkönyvbe: a futó kiadás ([`ft-deploy status`](../deploy.md)), a K1–K10 állapota; `ft-backup full`, és a binlog-feltöltés frissessége (`ft-monitor check`).
2. **A bérlő éles technikai felhasználója.** A bérlő a NAV Online Számla éles felületén létrehozza a technikai felhasználót (számlabeküldési és lekérdezési jogosultsággal, a szoftverazonosító az 1. pont K8 szerinti). **A kulcsokat soha nem chatben és nem fájlban adja át**: kizárólag a „NAV-kulcsok” oldalon (4. lépés). A NAV felületének pontos menete a NAV-tól függ; nincs kipróbálva.
3. **Platformkapcsoló (Z2).** Az `/etc/fountaintrade/app.env`-ben `INVOICING_HU_NAV_PRODUCTION_ENABLED=true`, majd új kiadás vagy a konténerek újraindítása ([`routine.md`](routine.md) „frissítés”); `<artisan> ft:preflight --strict`: az `invoicing-nav-production-consistency` `WARN`, tudatos döntésként jegyzőkönyvezve. Hatás: a bérlő Tulajdonosa a „NAV-kulcsok” oldalon jóváhagyhatja az éles használatot (Z5); **jóváhagyásig az „Éles” környezet nem választható, és számla sem megy éles hosztra**.
3/a. **Éles jóváhagyás (Z5), bérlőnként.** A bérlő Tulajdonosa, kétfaktoros belépéssel, a „NAV-kulcsok” oldal „Éles használat jóváhagyása” szakaszában beírja a cég adószámát (vagy pontos nevét) és a jelszavát; a jóváhagyás a K11 írásos jóváhagyás **rendszerbeli párja**, nem helyettesíti azt. Ezt a lépést a rendszer nem végzi el magától, és ebben a szeletben sem futott le éles bérlőn.
4. **Éles kulcsok mentése és igazolása (Z4).** A bérlő Tulajdonosa, kétfaktoros belépéssel, a „NAV-kulcsok” oldalon az „Éles” környezetnél megadja az öt adatot, a fiókja jelszavával megerősíti. A rendszer `tokenExchange`-et hív az éles hoszton: **ez az első éles NAV-hívás**, számlát nem tartalmaz. Siker: „az új adatok aktívak”; audit: `invoicing.nav_credentials.changed`. Hiba esetén a korábbi adatok maradnak; a hibakód a futtatókönyv 2. pontja szerint értelmezendő.
5. **Bérlői flag (Z3), csak erre a bérlőre.** `<artisan> ft:flag:enable invoicing-hu.nav-production --tenant=<id> --by="<név>" --reason="TD31 jóváhagyás <dátum>"`; ellenőrzés: `<artisan> ft:flag:list --tenant=<id>`, `ft:preflight`; a tényleges környezetet az admin nézet „NAV-kapcsolat” kártyája és az első tranzakció `environment` mezője mutatja.
6. **Az első éles számla.** A bérlő kis összegű, valódi számlát állít ki (magyar vevő, forint, 27/18/5% vagy alanyi adómentes eladó: a TD8 hatókör). Figyelés: `/admin/invoicing`, `<artisan> ft:invoicing-hu:status`, a naplóban `invoicing_hu.nav.request_failed`/`invoicing-own.tax_report.*`. Elvárt: az adatszolgáltatás `accepted` (esetleg `accepted_with_warnings`: a figyelmeztetés kódjait a futtatókönyv szerint értelmezni). Kézi ellenőrzés a NAV éles webes felületén (a számla ott látszik); `<artisan> ft:invoicing-own:verify --tenant=<id>` hibátlan.
7. **Megfigyelési hét.** Naponta: az admin nézet (függő sorok kora, elutasított és felfüggesztett sorok, a megszakító, a hibaarány), `ft-monitor check`, a visszapattanások. Küszöbök a továbblépéshez: nincs `rejected` vagy `halted` sor; a függő sor legrégebbi kora a 4 órás figyelő-küszöb alatt; a kiállítás-tiltás nem lépett életbe; minden számla a NAV-ban is látszik.
8. **További bérlők.** Bérlőnként új K11 jóváhagyás, ugyanez a 2., 4., 5. lépés (a 3. lépés nem ismétlődik). A korlátozott bevezetés rendje: [`design.md`](../modules/Invoicing/own-invoicer/design.md) 14. pont.

## 4. Visszalépés

A kiállított bizonylatok érvényesek maradnak, és **a függő adatszolgáltatás nem állítható le** (a kötelezettség fennáll). A visszalépés ezért szintenként történik; mindegyik mellett: mit okoz, mi nincs kipróbálva.

| Cél | Lépés | Figyelem |
|---|---|---|
| Új számla ne készüljön | `INVOICING_OWN_ISSUANCE_ENABLED=false` az `app.env`-ben és új kiadás; vagy egy bérlőre: `<artisan> ft:flag:disable invoicing-own.provider --tenant=<id>` | a függő beküldések tovább futnak; kipróbálva helyben |
| Egy bérlő beküldése álljon | `<artisan> ft:flag:disable invoicing-hu.nav-reporting --tenant=<id>` | a sorok kapuja zár (`paused`, `feature_disabled`), de a **határidő fut tovább** (24 óra után a kiállítás tilos); csak rövid időre szabad |
| Egy bérlő ne jelentsen éles hosztra | `<artisan> ft:flag:disable invoicing-hu.nav-production --tenant=<id>` | **veszély:** az **új** beküldések ezután a **teszt** hosztra mennek (a `NavReportingEnvironment::for()` szerint), ami az adatszolgáltatást nem teljesíti; a már elküldött éles tranzakciók állapotát a rendszer a tranzakcióban rögzített környezettel kérdezi. Csak akkor, ha nincs éles függő sor (`/admin/invoicing`), és a bérlő már nem állít ki számlát. Kód szerint igaz, **nincs kipróbálva** |
| A platform ne ismerjen éles hosztot | `INVOICING_HU_NAV_PRODUCTION_ENABLED=false` és új kiadás | **veszély:** a hoszt-őr a nyitott éles tranzakciók állapotlekérdezését is elutasítja (`nav_not_configured`, újrapróba), amíg a kapcsoló újra BE nincs; csak akkor, ha nincs nyitott éles tranzakció. Kód szerint igaz, **nincs kipróbálva** |
| Kulcs-kompromittálódás | a [`own-invoicer-runbook.md`](own-invoicer-runbook.md) 5. pontja | a bérlő a NAV felületén új kulcsot generál, a „NAV-kulcsok” oldalon rotál |

**Őr (TD31 követés):** a Z3 (`invoicing-hu.nav-production`) kikapcsolását, törlését és `purge`-ölését a Core `FeatureChangeGuard` szerződésen át az InvoicingHu őre **megtagadja**, amíg a bérlőnek éles nyitott (`prepared`, `sent`, `unknown`) NAV-tranzakciója vagy nem lezárt beküldési sora van (platformhatókörben: bármelyik bérlő éles nyitott tranzakciója); a `ft:flag:disable` kifejezett hibaüzenettel hibázik. A Z5 jóváhagyás visszavonására ugyanez érvényes. **A Z2 (környezeti változó) kikapcsolását a kód nem tudja megtagadni** (nem futásidejű állapot): ott továbbra is a fenti szabály betartása szükséges (nincs nyitott éles tranzakció), amit az őr a Z3-on és a Z5-ön már részben kikényszerít. Kipróbálva PHPUnit-tal; éles hoszton nincs kipróbálva.

## 5. Ami ebből nem része a szeletnek

- Az éles kapcsolók bármelyikének bekapcsolása, a `compose.prod.yaml` vagy az `app.env` módosítása, éles kulcs bármilyen kezelése.
- Az éles bérlő kiválasztása és a K1–K2 jogi és könyvelői válaszok beszerzése.
- A NAV éles felületén végzendő lépések (technikai felhasználó létrehozása, ellenőrzés): ezek a bérlő teendői.
