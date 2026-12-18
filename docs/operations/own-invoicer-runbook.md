# A saját számlázó üzemeltetési futtatókönyve

Állapot: 2026-12-18 (OI19). A saját számlázó (`invoicing-own` + `invoicing-hu`) hibaeseteinek teendői. Minden lépés parancsra, felületre vagy dokumentumra hivatkozik. **Az éles NAV-ot a rendszer még nem hívja (TD31, a Tulajdonos jóváhagyása kell)**; a lépések a hamis NAV-val, a helyi tesztekkel és a NAV tesztkörnyezeti méréssel (OI11) vannak alátámasztva. Ami **nincs kipróbálva**, az az adott pontnál „Nincs kipróbálva” jelzéssel áll.

## 0. Alapok

**Parancsok futtatása éles gépen.** Az alábbi `<artisan>` jelölés ezt jelenti (a pontos alakot lásd [`routine.md`](routine.md), [`email.md`](email.md)):

```
docker compose -p fountaintrade -f compose.prod.yaml --env-file /etc/fountaintrade/app.env exec -T app-<szín> php artisan
```

**Hol látszik az állapot:**

| Felület | Mit mutat |
|---|---|
| Platform admin → „Saját számlázó” (`/admin/invoicing`) | bérlőnként a függő, elutasított és felfüggesztett adatszolgáltatási sorok és a legrégebbi függő kora, a kiállítás-tiltás, a NAV-megszakító és a nyitott kimaradások, a NAV-hívások hibaaránya műveletenként, a függő PDF-ek, a kiállítástól az elfogadásig mért idő (medián, 95. percentilis), a levelek visszapattanási aránya. **Vevőadatot nem mutat.** Csak platform-adminnak érhető el (más: 404). |
| Platform admin → „Rendszerállapot” (`/admin/system`) | a `/health/metrics` számai (a saját számlázó mérőszámai ugyanott, `invoicing` kulcs alatt: [`../monitoring.md`](../monitoring.md) 8. pont) |
| `ft-monitor check` a gazdagépen | az `invoicing` ellenőrzés: `warn`, ha egy bizonylatnak a riasztási határnál (alapból 15 perc) régebben nincs PDF-je, van felfüggesztett (`halted`) adatszolgáltatási sor, vagy a NAV-megszakító nyitva van |
| `<artisan> ft:invoicing-hu:status` | a NAV-tranzakciók száma környezetenként és állapotonként, a nyitott tranzakciók legrégebbi kora |
| `<artisan> ft:invoicing-own:check-deadlines` | a határidő-figyelő kézi futtatása (ütemezve 5 percenként); a küszöbök: [`../modules/InvoicingOwn/details.md`](../modules/InvoicingOwn/details.md) „Határidő-figyelő és kiállítás-tiltás (OI18)” |
| `<artisan> ft:preflight` | a beállítások ellenőrzése ([`preflight.md`](preflight.md)): `invoicing-*` sorok |

**Naplóesemények** (strukturált JSON-sorok a konténer naplójában, `docker logs <app-szín>`; a mezők csak azonosítók, kódok és számlálók, titok és személyes adat nélkül; a lista a `tests/Unit/Logging/InvoicingLogEventsTest.php` próbájában van rögzítve):

| Esemény | Szint | Mikor |
|---|---|---|
| `invoicing_hu.nav.request_failed` | warning / critical | egy NAV-hívás hibás vagy bizonytalan kimenetű (`operation`, `code`, `request_id`, `halted`) |
| `invoicing_hu.nav.outage_started` / `invoicing_hu.nav.outage_ended` | error / notice | a megszakító nyílt / zárt (`environment`, `scope`: `platform` vagy `tenant`, `tenant_id`, a végén `duration_seconds`) |
| `invoicing-own.tax_report.halted` | critical | egy bérlő adatszolgáltatása felfüggesztődött (`report_id`, `tenant_id`, `code`) |
| `invoicing-own.tax_report.paused` | warning | a feldolgozás kapuja zárva (pl. `feature_disabled`, `package_not_entitled`) |
| `invoicing-own.issue.sequence_guard` | error | a kiállítást a sorszám-védelem megtagadta (`reason`: `series_year_mismatch`, `issue_date_before_last_issued`, `series_exhausted`, `number_rejected_by_profile`) |
| `invoicing-own.issuance.blocked` / `unblocked` | error / notice | a határidő miatti kiállítás-tiltás be- / kikapcsolt |
| `invoicing-own.pdf.pending_stale` | critical | van a riasztási határnál régebbi, PDF nélküli bizonylat (a `ft:invoicing-own:complete-pdf` futása írja) |
| `invoicing.delivery.bounced` | warning | egy számlalevél visszapattant vagy panaszt kapott (`tenant_id`, `invoice_id`, `delivery_id`, `status`, `permanent`) |

## 1. NAV-kimaradás

**Tünet:** az admin nézeten a „Megszakító nyitva” jelzés és egy nyitott kimaradás; `invoicing_hu.nav.outage_started` napló; az `ft-monitor` `invoicing` ellenőrzése `warn`; a bérlői sorok „függő” száma nő.

1. Nézd meg az érintettséget: **Admin → Saját számlázó → „NAV-kapcsolat”**. `platform` hatókör: a NAV karbantartási módja (`MAINTENANCE_MODE`) vagy országos hiba; `tenant` hatókör: egy bérlő hívásai buktak (rossz kulcs vagy a bérlőt érintő hiba), a többi bérlő nem érintett.
2. `<artisan> ft:invoicing-hu:status`: a nyitott (`prepared`, `sent`, `unknown`) tranzakciók száma és kora.
3. Ellenőrizd a NAV oldalán, hogy van-e közzétett üzemzavar (külső, kézi lépés: a NAV Online Számla állapotoldala és közleményei). **Nincs kipróbálva**: a közlemények pontos helye a NAV-tól függ.
4. **Ne indíts kézi újraküldést és ne kapcsold ki a flaget.** A kiállítás nem áll le: a számlák kiállíthatók, a beküldés a kimaradás megszűnése után megy ki; a megszakító `probe_seconds` (alapból 30 s) időközönként egy próbahívást enged, és az első sikeres válasz zárja.
5. A határidő a kimaradás végétől számít (24 óra, F2 13/B. § (3)): a határidő-figyelő a kimaradás idejét levonja. Ellenőrzés: `<artisan> ft:invoicing-own:check-deadlines`.
6. A kimaradás vége: `invoicing_hu.nav.outage_ended` napló, az admin nézeten a megszakító zárva, és a függő sorok maguktól kimennek (percenként a `ft:invoicing-own:process-tax-reports`). Gyorsításhoz bérlőnként: `<artisan> ft:invoicing-own:process-tax-reports --tenant=<id>`.
7. Ha a megszakító a NAV helyreállása után sem zár: `<artisan> ft:invoicing-hu:probe token --tenant=<id>` (a bérlő tesztkulcsaival; **éles környezetre a parancs nem alkalmas**) és a `ft:preflight` `invoicing-nav-*` sorai; a megszakító a Redis-gyorsítótár kulcsain él, 24 óra után lejár.

**Kipróbálva:** a megszakító nyitása és zárása, a tartós napló, a határidő számítása kimaradással (hamis NAV, `NavOutageLogTest`, `OwnReportingDeadlinesTest`). **Nincs kipróbálva:** valódi NAV-kimaradás.

## 2. Felfüggesztett (`halted`) bérlő

**Tünet:** az admin nézeten a bérlő sorában „Felfüggesztett” > 0; `invoicing-own.tax_report.halted` napló (a `code` az ok); a bérlő a határidő-figyelőtől értesítést kap, 24 óra után a kiállítás is tiltott.

1. Az ok: az `invoicing-own.tax_report.halted` napló `code` mezője, vagy a bérlő audit-naplója. Gyakori kódok: a NAV hitelesítési hibái (`INVALID_SECURITY_USER`, `INVALID_REQUEST_SIGNATURE`: a technikai felhasználó vagy a kulcsok hibásak), `recovery_attempts_exhausted`, `submission_attempts_exhausted` (a próbák elfogytak).
2. Amíg egy bérlőnek van `halted` sora, **a bérlő többi sora sem megy ki** (nincs értelme tovább próbálni ugyanazzal a hibával).
3. Hitelesítési hiba: kérd meg a bérlő Tulajdonosát, hogy a NAV Online Számla felületén ellenőrizze a technikai felhasználót, és a rendszerben a **„NAV-kulcsok”** oldalon (`/app/invoicing/hu/nav-keys`) mentse el a javított kulcsokat. A mentés a kulcsok `tokenExchange` próbájával igazol, majd a `NavTechnicalUserCredentialsChanged` esemény **automatikusan felszabadítja** a bérlő felfüggesztett sorait (audit: `invoicing-own.tax_report.released`); a sorok ezután maguktól kimennek.
4. Ha a felfüggesztés oka nem a kulcs (a próbák elfogytak), előbb az okot kell megérteni: a platform üzemeltetője a hibát vizsgálja (`docker logs <app-szín>`, az `invoicing_hu.nav.request_failed` sorok `request_id`-jával a NAV felé). Ha az ok megszűnt (vagy tartós hiba esetén a **3. pont**, a 48 órás bejelentés megtörtént), kézzel szabadítható fel: `<artisan> ft:invoicing-own:release-halted --tenant=<id> --reason="<miért biztonságos újrapróbálni, legalább 10 karakter>" --by=<ki>`; egy sorra: `--report=<id>`. Az indoklás 10–500 karakter, egy sor, és **nem tartalmazhat jelszót, kulcsot vagy vevő személyes adatot** (az audit-naplóba kerül); a `--by` legfeljebb 64 karakter (betű, számjegy, `. _ : @ -`). A parancs a felfüggesztett sorokat visszateszi a sorba (audit: `invoicing-own.tax_report.released`, `source` = `operator`, az indoklással és a sorazonosítókkal), és a percenkénti feldolgozás viszi tovább (gyorsítás: `ft:invoicing-own:process-tax-reports --tenant=<id>`). **Ne futtasd vakon:** ha az ok megmaradt, a sor a próbák után újra felfüggesztődik, és a próbaszámláló nullázódik.
5. Ellenőrzés: **Admin → Saját számlázó**: a bérlő sora eltűnik, `<artisan> ft:invoicing-own:check-deadlines` feloldja a tiltást (audit: `invoicing-own.issuance.unblocked`).
6. A bérlő a számlalistán maga is újraküldheti az elutasított vagy felfüggesztett sort („Bejelentés újraküldése”; `invoicing.invoices.issue` jogosultság, legfeljebb 5 kézi újraküldés soronként, 5 perc várakozási idővel; audit: `invoicing-own.tax_report.retried`). Ha a limitet elérte, a kézi parancs marad.
7. Az elutasított szülőre váró javító okirat (sztornó, módosítás) nem tilt: a határidő-figyelő `waiting` riasztást ad a bérlőnek, amikor a szülő elutasítása óta a beállított munkanap eltelt. A szülő újraküldése (6. pont) után a sor magától megy ki.
8. Csomag- vagy flagvesztés a már kiállított bizonylatok bejelentését, állapotlekérdezését és exportját nem állítja le (terv 9.2); csak az új kiállítást.

**Kipróbálva:** a felfüggesztés, a kulcsmentés utáni felszabadítás és a kézi felszabadító parancs (egy bérlő, egy sor, érvénytelen beállítások, más bérlő érintetlen, audit) hamis NAV-val. **Nincs kipróbálva:** valódi NAV-hitelesítési hiba és javítás.

## 3. 48 órás bejelentés (saját oldali üzemzavar)

**Mikor:** a határidő-figyelő a 40. órán sürgős értesítést küld a bérlő Tulajdonosának: ha a **saját oldali** üzemzavar (a rendszer, nem a NAV) 48 óránál tovább tart, az üzemzavart a 48. óra letelte előtt be kell jelenteni a NAV-nak, és az adatokat kézzel kell rögzíteni (F2, 13/B. § (5)). A rendszer **nem jelent be a NAV-nak**: ez a bérlő feladata.

1. Állapítsd meg, hogy az ok saját oldali-e (felfüggesztés, lejárt próbák, a platform hibája) vagy NAV-oldali (1. pont: a határidő a kimaradás végétől számít, nincs bejelentési kötelezettség).
2. Értesítsd a bérlőt (e-mail a Tulajdonosnak: [`../pilot/troubleshooting.md`](../pilot/troubleshooting.md)) a teendőkről: a NAV Online Számla webes felületén az üzemzavar bejelentése (a pontos felület és űrlap a NAV oldalán található; **nincs kipróbálva**), és az érintett számlák adatainak kézi rögzítése ugyanott.
3. Az érintett számlák adatai a bérlőnek a saját számlázó **tömeges exportjából** (`/app/invoicing/own/exports`) vagy a számlák PDF-jéből állnak rendelkezésre.
4. A platform oldalon: a kiváltó ok elhárítása (2. pont), a sorok kimenetele (percenként), majd az eset rögzítése a [`go-live-runbook.md`](go-live-runbook.md) jegyzőkönyvében.
5. A 3 munkanapos javítatlan elutasítás (`rejected`) esete ugyanez a menet: a hibát el kell hárítani, vagy az adatszolgáltatást kézzel kell teljesíteni (F2, 13/A. § (7)); a figyelő erről is értesít.

**Nincs kipróbálva:** a bejelentés a NAV felületén, a kézi rögzítés.

## 4. Technikai érvénytelenítés kézi útja (TD17)

A technikai érvénytelenítés (hibás, de a NAV által már elfogadott adatszolgáltatás visszavonása) **gépi úton nincs megvalósítva** (TD17: az első kiadásban nem; a jóváhagyás a NAV webes felületén történik).

1. A bérlő azonosítja a hibásan jelentett számlát (sorszám, `external_reference` a számla részletein).
2. A NAV Online Számla webes felületén a bérlő elsődleges felhasználója kéri az érvénytelenítést, és ugyanott hagyja jóvá (**nincs kipróbálva**; a menet a NAV felületétől függ).
3. A rendszerben a számla nem módosítható: ha a számla tartalma is hibás, **sztornó vagy módosító bizonylat** készül (a számlalistán a „Sztornó” és „Módosítás”), amely új adatszolgáltatást indít.
4. Az eset a platform oldalon nem igényel beavatkozást; ha a bérlő segítséget kér, az `external_reference` és a naplóban az `invoicing_hu.nav.request_failed` sorok `request_id`-ja azonosítja a hívást.

## 5. Kulcs-kompromittálódás

**A bérlő NAV-kulcsai** (technikai felhasználó, jelszó, aláíró- és cserekulcs; az adatbázisban az `APP_KEY`-jel titkosítva):

1. A bérlő a NAV Online Számla felületén új kulcsot generál (a régi ott érvénytelenné válik).
2. A rendszerben a **„NAV-kulcsok”** oldalon (`/app/invoicing/hu/nav-keys`) rotál: az új készlet függőként mentődik, a `tokenExchange` próba igazolja, és csak siker után váltja le az aktívat; audit: `invoicing.nav_credentials.changed` (érték nélkül).
3. Ha a kulcs közben érvénytelen lett, az adatszolgáltatás felfüggesztődik: 2. pont.

**A platform titkai** (`APP_KEY`, az adatbázis, az alkalmazás-fájlok vödrének kulcsa): [`secrets-inventory.md`](secrets-inventory.md) 6. pont és [`../app-key-rotation.md`](../app-key-rotation.md) (az `APP_KEY` forgatása a bérlői kulcsok újratitkosításával). Az `APP_KEY` kompromittálódásánál **minden bérlő NAV-kulcsát** forgatni kell (az 1–3. lépés bérlőnként), mert a titkosított készlet olvashatóvá válhat.

**Vészleállítás:** a bérlői flag kikapcsolása (`<artisan> ft:flag:disable invoicing-hu.nav-reporting --tenant=<id>`) leállítja a bérlő beküldését (a sorok kapuja zár, a határidő fut tovább); platformszinten az `INVOICING_OWN_ISSUANCE_ENABLED=false` és új kiadás. A szoftverazonosító nem titok.

**Nincs kipróbálva:** valódi `APP_KEY`-forgatás éles gépen ([`secrets-inventory.md`](secrets-inventory.md) 6. pont).

## 6. Visszapattanások

**Tünet:** az admin nézeten a „Levelek” kártyán a visszapattanási arány nő, vagy egy bérlő a lista elején áll; `invoicing.delivery.bounced` napló.

1. **Admin → Saját számlázó → „Levelek”**: az arány a platformon és a bérlők visszapattanás-számai. Egy-két bérlőre koncentrált arány: a bérlő vevői címei hibásak; a platformon általános emelkedés: a küldési infrastruktúra.
2. Tartós (hard) visszapattanásnál a rendszer a címet a bérlőnél automatikusan **tiltólistára** teszi (`invoicingmail_blocks`); a bérlő a számla „Kézbesítések” részén látja az állapotot, és új címet adhat meg.
3. Általános emelkedésnél: `<artisan> ft:preflight` (a `mail-resend-*` és az `invoicing-delivery-webhook` sorok), a feladó-domain (SPF, DKIM, DMARC) és a Resend állapota: [`email.md`](email.md). Ha a webhook-titok hiányzik (`RESEND_WEBHOOK_SECRET`), a visszapattanások **nem jutnak el** a rendszerig, és az arány alulmért.
4. Elakadt kézbesítések: `<artisan> ft:invoicing:reconcile-deliveries --dry-run`, majd a kapcsoló nélkül (újraindítja a beragadt sorokat, lezárja a túl régieket).
5. A megőrzés: `<artisan> ft:invoicing:prune-deliveries` (ütemezve).

**Nincs kipróbálva:** valódi Resend-kézbesítés és -visszapattanás.

## 7. A sorszám-ellenőrzés hibája

**Tünet:** `<artisan> ft:invoicing-own:verify` hibával zár, vagy `invoicing-own.issue.sequence_guard` napló jelenik meg.

1. A kiállított bizonylatok és a PDF-lenyomatok **megváltoztathatatlanok** (adatbázis-trigger): **adatbázisban kézzel javítani tilos**, és nem is lehetséges.
2. Futtasd bérlőre szűkítve: `<artisan> ft:invoicing-own:verify --tenant=<id>` (a PDF-ek olvasása nélkül gyorsabb: `--skip-pdf`). A kimenet azonosítókat, sorszámokat és a hiba fajtáját írja, titkot és vevőadatot nem.
3. A hiba fajtái és jelentésük:
   - `payload digest mismatch`, `payload is not canonical`, `payload is not valid JSON`: a bizonylat tartalma és a lenyomata eltér; **sérülés vagy illetéktelen módosítás gyanúja**.
   - `stored PDF SHA-256`, `SHA3-512` vagy `size mismatch`: a tárolt PDF más, mint amit a rendszer elmentett (az objektumtár sérülése vagy csere).
   - `the sequence has a gap or does not start at 1`, `the counter does not follow the last issued number`: hézag vagy hibás számláló a számlatömbben.
   - `the document type and its original reference disagree`, `the modification index does not follow the previous one`, `a document follows the storno of its original`, `the storno totals are not the exact negative`: hibás módosítási lánc.
4. **Először állítsd le az érintett bérlő kiállítását** (`<artisan> ft:flag:disable invoicing-own.provider --tenant=<id>`), hogy ne keletkezzen újabb bizonylat a hibás tömbön, és rögzítsd a kimenetet.
5. Vesd össze a legutóbbi mentéssel ([`backup-restore-runbook.md`](backup-restore-runbook.md)): a mentésből visszaállított **másolaton** futtasd ugyanezt az ellenőrzést; ha a másolat hibátlan, a hiba a mentés óta keletkezett. A visszaállítás a gépen **nem** írja felül a bizonylatokat: a döntés a Tulajdonosé és a jogi/könyvelői véleményé.
6. A `sequence_guard` napló (a `reason`): `issue_date_before_last_issued` az óra visszaállását jelzi (ellenőrizd a gép idejét: [`vps-acceptance.md`](vps-acceptance.md)); `series_exhausted`: a bérlőnek új számlatömb kell; `series_year_mismatch`: évváltás utáni új számlatömb; `number_rejected_by_profile`: az országprofil szabálya elutasította a sorszám alakját.

**Nincs kipróbálva:** valódi, éles adatbázison fellépő eltérés; a mentésből való összevetés a gépen.

## 8. A NAV-specifikáció változásának követése

A rendszer a NAV Online Számla 3.0 hivatalos sémáit (`invoiceApi.xsd`, `invoiceData.xsd`, `invoiceBase.xsd`, `common.xsd`) változtatás nélkül tartalmazza a `modules/InvoicingHu/tests/Nav/Xml/schema/` alatt; minden generált XML érvényessége ellen tesztelt.

1. **Figyelés (kézi, külső):** a NAV Online Számla fejlesztői oldalának közleményei és a séma-változásnapló (a forrás-URL-ek és a letöltés napja: [`../modules/InvoicingHu/details.md`](../modules/InvoicingHu/details.md)). Havonta egyszer nézd át; **nincs automatikus értesítés**.
2. Új séma-verzió: az új `*.xsd` fájlokat tedd a fenti mappába, és futtasd a modul tesztjeit (`docker compose run --rm test php artisan test --compact modules/InvoicingHu`): a hamis NAV és az XML-építők sémaellenőrzése jelzi a különbséget.
3. A tesztkörnyezeti igazolás: `<artisan> ft:invoicing-hu:probe token --tenant=<id>` és a mérőparancs (`ft:invoicing-hu:measure`, esetek: a parancs súgója); a mért válaszok rögzítése a modul dokumentációjában.
4. Kiadás csak zöld CI-vel és a Tulajdonos jóváhagyásával; az éles NAV bekapcsolása külön (TD31).
5. A bejövő számlák lekérdezése (OI21) ugyanezt a sémát használja: a változás azt is érinti.

**Nincs kipróbálva:** valódi séma-váltás; a NAV közleményeinek automatikus követése nincs megvalósítva.

## 9. Mikor fordulj a Tulajdonoshoz

- minden **jogi vagy könyvelői** kérdés (a 48 órás bejelentés pontos teendői, a sorszám-hézag magyarázata a NAV-nak, TD13, TD14);
- az **éles NAV** bármilyen bekapcsolása (TD31);
- a bérlők értesítése adatvédelmi eseménynél (D5).
