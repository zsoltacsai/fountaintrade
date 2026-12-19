# ReceiptData – éles bekapcsolás ellenőrzőlistája és nyitott kérdések

Állapot: 2026-12-07. **Az éles NAV eNyugta beküldés nincs bekapcsolva; a bekapcsolás külön tulajdonosi döntés.** Ez a dokumentum az előkészítést rögzíti: mit kell elvégezni, mielőtt bárki az éles végpontot használná, és mi nincs még igazolva. A kód- és konfigurációs részletek: [`details.md`](details.md) („Éles környezet előkészítése”, „Készpénz-kerekítés”, „Beküldési határidő figyelése”).

Forrás: NAV Nyugta-adatszolgáltatás interfészleírás v1.2 (github.com/nav-gov-hu/eRECEIPT, `docs/specification/NAV_Nyugta_adatszolgaltatas_IF_specifikacio_v1.2.pdf`, 4. fejezet és 2.1.3): éles `https://receipt-if.enyugta.nav.gov.hu/v1/…`, felhasználókezelő `https://uam.nav.gov.hu`; teszt `https://bv-receipt-if.enyugta.nav.gov.hu/v1/…`, felhasználókezelő `https://uam-test.nav.gov.hu`.

## Fontos kikötés a jogszabályi hátterről

A NAV specifikáció a **2023-as állapotot** tükrözi. A hatályos szabályt (**8/2025. (III. 31.) NGM rendelet**, **Áfa tv. 11. melléklet**) a **könyvelővel kell megerősíteni** az élesítés előtt: a beküldési határidőt, a napi összesítés módját, a módosító bizonylatok kezelését és a kerekítés elszámolását. Ebben a repóban a rendelet szövege nem lett lekérve és nem lett ellenőrizve; ahol lent szabály szerepel, az a specifikációból és a tulajdonosi döntésből származik, nem jogszabályi igazolásból.

## Ellenőrzőlista az élesítéshez

Minden pont külön jelölendő (dátum, ki). A sorrend kötött.

### A. Előfeltételek (kód és üzleti oldal)

1. [ ] **Jogi/könyvelői megerősítés a modellről:** a Vendolum nem e-pénztárgép (tulajdonosi döntés, 2026-12-07: nincs engedélyeztetés, a felhőalapú e-pénztárgép igazgatási díja 1 000 000 Ft, ügyintézés kb. 30 nap + típusvizsgálat, 8/2025. (III. 31.) NGM rendelet; újragondolás 500 előfizetőnél), hanem számítógépes nyugtázás + eNyugta adatszolgáltatás. Jogszerű-e ez engedély nélkül a Vendolumra? (A forgalmazói tájékoztató erről nem szól.) **Írásos válasz nélkül az élesítés nem indulhat.**
2. [ ] A könyvelő megerősítette a lenti „Nyitott könyvelői / NAV kérdések” listát, különösen a kerekítést és a módosító bizonylatot; a válasz rögzítve a naplóban.
3. [ ] **Kötelező előfeltétel, fail-closed:** a POS ténylegesen alkalmazza a készpénz-kerekítést (`details.md`, „POS-szerződés”): a kassza kerekített összeget kér és ad vissza, a bizonylaton külön sor a kerekítés, élesben kipróbálva. Amíg ez nincs meg, a `RECEIPT_DATA_POS_CASH_ROUNDING_READY` marad `false`, és az éles beküldés `pos_cash_rounding_missing` blokkolóval **megáll** (a sandbox nem érintett). A `true` értéket csak a POS-kerekítés megvalósítása és élesben igazolása után szabad beállítani. Ellenőrzés a flag-bekapcsolás előtt: `docker compose exec app php artisan ft:receipt-data:production-readiness <tenant-id>` (NAV-hívás nélkül; `NOT READY`, ha a POS-kerekítés, az éles hitelesítő vagy a beküldési flag hiányzik). **E nélkül a beküldött összeg eltér a ténylegesen fizetettől.**
4. [ ] Legalább egy teljes napot sandboxban átvittünk a végleges kerekítési szabállyal, és a `receipt/list` egyeztetés rendben volt.
5. [ ] A határidő-figyelés (`ft:receipt-data:check-deadlines`, naponta 08:00) fut az ütemezőn, és az értesítések eljutnak a bérlő tulajdonosához (a próba a staging/pilot környezetben, hamis nap adattal).

### B. Regisztráció és hozzáférés a NAV-nál

6. [ ] Az adózó regisztrált a NAV nyugta-adatszolgáltatásra (az eNyugta szolgáltatás igénylése, **éles** környezet).
7. [ ] Az éles felhasználókezelőben (**https://uam.nav.gov.hu**; nem az `uam-test`) létrejött a **technikai felhasználó** a nyugta-adatszolgáltatás jogosultsággal; megvan a login, a jelszó, az aláírókulcs (`signing_key`), a cserekulcs (`exchange_key`) és az adószám. A teszt felhasználó (`uam-test.nav.gov.hu`) adatai **nem** használhatók élesben, és fordítva.
8. [ ] A **nyugtakiállító szoftver** az éles környezetben is regisztrálva van (`issuing-software/create`, név: `Vendolum`, `receipt-data.issuing_software_name`). A felületen a regisztráció gombja csak a sandboxot éri; az éles regisztráció és az éles `vat-category/list` ellenőrzése külön, kézi/üzemeltetői lépés (nincs rá felület és nincs rá automata). A NAV éles ÁFA-kategóriáit (`0%`, `5%`, `18%`, `27%`, `Alanyi adómentes`, `Egyéb` a sandboxban) egyeztetni kell a bérlői megfeleltetéssel.

### C. Titkok és konfiguráció

9. [ ] Az éles hitelesítők **titokként** kerülnek be, nem a tárba, nem a naplóba, nem a környezeti fájlba. **Ajánlott út (2026-12-19):** a bérlő Tulajdonosa a beállítások oldal „Éles NAV eNyugta kapcsolat” szakaszában, kétfaktoros belépéssel: előbb **jóváhagyja az éles használatot** (adószám vagy név beírásával; ehhez a 12. pont kapcsolója kell), majd megadja az öt adatot; a rendszer a NAV-nál ellenőrzi, és csak siker után menti (**ez az első éles NAV-hívás**). Régi út (ellenőrzés nélkül, CLI): `docker compose exec app php artisan ft:receipt-data:production-credentials <tenant-id>` (kérdésekre; titkosított `receipt_data_production_credentials` tábla, auditált). Ellenőrzés: `ft:receipt-data:submit <tenant> <nap> --dry-run` éles flagnél kiírja az éles végpontot, hitelesítés nélkül.
10. [ ] A **mentés** elkészült az élesítés előtt (`docs/backup.md`), a rollback terv megvan (lásd G).
11. [ ] A határidő-figyelés kezdőnapja az éles hitelesítők mentésének napja: ezért a 9. pontot közvetlenül az élesítés napján (vagy előtte pár nappal, a tényleges élesítés napjával) kell elvégezni, hogy a korábbi napokra ne érkezzen riasztás.

### D. A kapcsolók bekapcsolása (két külön lépés, tulajdonosi jóváhagyással)

12. [ ] **Üzemeltetői kapcsoló** (előtte `ft:receipt-data:production-readiness` kimenete `The preconditions are met`): `RECEIPT_DATA_PRODUCTION_ENABLED=true` az éles környezetben (`compose.prod.yaml`/környezeti változó; alapértéke `false`), a szolgáltatás újraindítása/image-csere. Ez önmagában semmit nem küld.
13. [ ] **Bérlői flag** (csak a 12. pont után; fordított sorrendben a flag önmagában nem nyit éles végpontot: a beküldések `sandbox` környezetűek maradnak, a `production-readiness` figyelmeztet, és a javítás az üzemeltetői kapcsoló bekapcsolása, a már sandbox sorokhoz nem kell nyúlni, mert az első éles beküldés felülírja őket): `docker compose exec app php artisan ft:flag:enable receipt-data.enyugta-production --tenant=<id> --reason="<indok>"` (a `receipt-data.enyugta` és a `receipt-data.enyugta-submission` flag mellett). Csak most nyílik meg az éles végpont az adott bérlőnek.
14. [ ] **Első éles nap:** kézi beküldés egy lezárt napra: `ft:receipt-data:submit <tenant> <nap> --dry-run`, majd élesen; a kimeneten a végpont `https://receipt-if.enyugta.nav.gov.hu/v1/`, az állapot `submitted`. A NAV azonosítót (`<adószám 8>_<YYYYMMDD>_<n>`) rögzíteni a naplóban.
15. [ ] A következő napokon a napi összesítő beküldése (kézi vagy a felületről) 3 naptári napon belül; a határidő-riasztások nem érkeznek.

### E. Kapcsolók kikapcsolása (visszaállás)

16. [ ] Szükség esetén: a bérlői flag kikapcsolása (`ft:flag:disable receipt-data.enyugta-production --tenant=<id> --reason="<indok>"`) azonnal megszünteti az éles küldést; a még sorban álló éles sorok érintetlenül `queued` / `retry_scheduled` maradnak (kérés nélkül), a flag újrabekapcsolásakor folytatódnak. **Őr (2026-12-19):** a flag kikapcsolása megtagadva (kifejezett hibaüzenettel), amíg éles nyitott (`queued`, `submitting`, `retry_scheduled`, `conflict` vagy bizonytalan kimenetelű) beküldés van; előbb azokat kell lezárni. A teljes leállítás: `RECEIPT_DATA_PRODUCTION_ENABLED=false` (ezt a kód nem őrzi: nyitott éles sor mellett ne kapcsold ki).
17. [ ] A már elfogadott éles nap adatát a rendszer nem küldi újra és nem módosítja (`/receipt/modify` nincs megvalósítva). Hibásan elfogadott napot a NAV felületén/könyvelővel kell helyesbíteni; a flag kikapcsolása ezt **nem** teszi meg.
18. [ ] Hibás éles beküldés után: ellenőrizni a sorok állapotát (`Napi összesítő` → Beküldés), a `rejected` / `failed` / `conflict` soroknál a NAV oldalán a `requestId`-val (`last_request_id`) keresni; **sandbox-beküldéssel éles sort felülírni tilos** (`production_submission_exists` blokkolja).
19. [ ] Az éles hitelesítők visszavonása/cseréje: új mentés a 9. pont parancsával (auditált), a NAV felhasználókezelőben a régi felhasználó letiltása.

### F. Üzemeltetés élesben

20. [ ] A 08:00-s határidő-riasztásokat valaki figyeli (tulajdonosi értesítés + `warning` napló `receipt_data.deadline_at_risk`); a `overdue` riasztás azonnali beavatkozást és könyvelői egyeztetést jelent.
21. [ ] A `ft:receipt-data:process-due` (5 percenként) fut; a `queued`/`retry_scheduled` sorok nem ragadnak be.

### G. Mentés és rollback

- Mentés minden kiadás és az élesítés előtt (`docs/backup.md`). A séma bővítő (`environment` oszlop, `receipt_data_production_credentials`, `receipt_data_deadline_alerts`), az előző image is fut rajta (`compat`).
- Az élesítés visszaállítása nem adatvesztő: a kapcsolók kikapcsolása (E), az adatbázis érintetlen; a küldött éles napok a NAV-nál maradnak.

## Nyitott könyvelői / NAV kérdések

0. **Jogi alap (a legfontosabb nyitott kérdés).** A Vendolum nem e-pénztárgép, hanem számítógépes nyugtázás + nyugtaadat-szolgáltatás (tulajdonosi döntés, 2026-12-07; e-pénztárgép 500 előfizetőnél gondolandó újra). Kell-e bármilyen engedély, bejelentés vagy típusvizsgálat ehhez a modellhez a forgalmazó (Fountainbridge) vagy a bérlők részéről, és mely bérlői kör (pl. kiskereskedelmi, számítógépes nyugtára jogosult) használhatja? A forgalmazói tájékoztató erről nem szól.

A nyitott pontokról a döntésig a kód a lent jelölt (ideiglenes) választ használja. Egyik sem igazolt jogszabályi szöveggel; a hatályos szabályt a **8/2025. (III. 31.) NGM rendelet** és az **Áfa tv. 11. melléklete** adja, amelyet a könyvelővel kell megerősíteni.

1. **Módosító bizonylat napja és kapcsolata az eredetivel.** Melyik naphoz tartozik a módosító (visszáru, sztornó) bizonylat: a kiállításának napjához (a visszáru napja), vagy az eredeti nyugta napjához? Hogyan kapcsolódik az eredetihez a napi összesítésben (külön `modifyingDocument` sor, az eredeti napjának helyesbítése, vagy mindkettő)? *Ideiglenes:* a kód a visszáru **kiállítási napjához** köti, negatív `modifyingDocument` összeggel, az eredeti napot nem módosítja; az ÁFA-kategória az **eredeti eladás napi** ÁFA-kulcsa szerint oldódik fel. A sandbox mindkét változatot elfogadja, nem dönt.
2. **Az ÁFA soronkénti vagy összesített kerekítése.** Az Áfa tv. szerint tételenként, bizonylatonként vagy összesítve kell-e az ÁFA-t kerekíteni? *Ideiglenes:* a POS tételenként számol (fél felfelé, 0 tizedes), a NAV nettót és ÁFA-t nem kap, tehát a beküldés ettől független; a vevői nyugta ÁFA-összege viszont érintett.
3. **A kerekítési különbözet szerepeltetése a nyugtán.** Hogyan szerepeljen a készpénz-kerekítés a vevői nyugtán (külön „kerekítés” sor, a végösszeg része)? Része-e az ÁFA-alapnak, melyik adómérték csoportba számít a napi összesítésben, és hogyan kezelendő a visszáru kerekítése? *Ideiglenes:* a különbözet **nem ÁFA-alap**, a nettó/ÁFA bontást nem érinti; a NAV összesítőben a bizonylat legnagyobb bruttójú kategóriájába kerül (tulajdonosi döntés: a ténylegesen fizetett bruttó megy a NAV-nak).
4. **Beküldési határidő pontos számítása.** A „kibocsátás után 3 naptári nap” a kibocsátás napjától számított 3. nap vége-e (a kód: tárgynap + 3 naptári nap), és hétvége/ünnepnap módosítja-e? Mi a teendő, ha a határidő lejárt? *Ideiglenes:* a kód naptári napot számol, ünnepnapot nem.
5. **Több napi vagy időközi adatszolgáltatás.** Elfogadott-e egy napnál hosszabb tárgyidőszak egy adatszolgáltatásban, vagy mindig napi bontás kell? *Ideiglenes:* egy nap, egy adatszolgáltatás.
6. **Sorszámfolytonosság.** A NAV csak a kezdő sorszámot kéri; hézag figyelmeztetés nincs. Elvárás-e a folytonosság, és ha igen, hogyan jelezzük?
7. **Beküldött nap javítása.** Mikor és hogyan szabad egy elfogadott napot módosítani/érvényteleníteni (`/receipt/modify`, `/receipt/invalidate`)? Ez nincs megvalósítva; élesben a hibás nap javítása kézi.
8. **A „nyugta” felirat (POS-kapcsoló).** A POS Beállításaiban bérlőnként bekapcsolható, hogy a vásárlás utáni bizonylaton „nyugta” álljon „blokk” helyett (`pos.receipt.use_receipt_name`, alapból kikapcsolt). A kapcsoló csak a megnevezést váltja; a nyugta tartalmi követelményeit (az Áfa tv. és a 8/2025. (III. 31.) NGM rendelet szerinti kötelező adatok) a mostani bizonylat teljesíti-e, a könyvelő még nem erősítette meg. *Ideiglenes:* a felirat a tulajdonos döntése, a tartalom változatlan, a kapcsoló a NAV-beküldést nem érinti.

A válaszokat a `docs/modules/ReceiptData/handoff-log.md` naplóban és itt kell rögzíteni, a kódot (`BuildReceiptDataPreview`, `ReceiptSerialRange`) pedig csak a válasz alapján módosítani; a készpénz-kerekítést a ReceiptData nem számolja, a POS rögzített `roundingTotal` értékét veszi át.
