# Owner-döntések a pilot indulásához

Állapot: 2026-12-15 (a döntések rögzítése; a lap 2026-12-09-én készült; a D29 a csomagszerkezet és az árak; a D20–D26 a Billing B11 nyitott pontjainak döntése, a D27 az ÁFA-kerekítésé, a D28 a számla-megőrzésé). Ezek a döntések a Tulajdonosé (Zsolté); **ügynök nem hozza meg őket**, és nem hoz létre hozzájuk fiókot, kulcsot vagy URL-t. A „Döntés” mezők a Tulajdonos 2026-12-09-i szóbeli döntéseit rögzítik, amelyeket a koordináló (orchestrator) szál adott át; a tárba írt kulcsot, fiókot vagy URL-t egyik sem tartalmaz. Ahol a Tulajdonos a részletet a koordináló szálra bízta, a bejegyzés ezt jelzi. A lista a [`pilot-readiness-gap-analysis.md`](pilot-readiness-gap-analysis.md) hivatkozásainak (D1–D15) forrása. Minden tétel: mit blokkol, a lehetőségek, és egy **ajánlás**. A szolgáltatókra vonatkozó megjegyzések általános ismereten alapulnak, a repóban nem ellenőrizhetők: **a döntés előtt a szolgáltató oldalán ellenőrizendők** (ár, régió, funkciók, feltételek változhatnak).

A döntés rögzítése: dátummal a PR-ban vagy az átadási naplóban (a [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 10. pontja szerint) és ennek a lapnak a „Döntés” soraiban. **Ami a „Döntés” sorban nem szerepel, az nincs eldöntve**; a nyitott kérdések a lap végén, a „Nyitott pontok” szakaszban vannak.

## A döntések állapota (2026-12-10)

| Döntés | Állapot |
|---|---|
| D1 külső S3 | döntve: mentés Hetzner Object Storage, alkalmazás-fájlok Hostman S3 (a kiosztás javaslat: a Tulajdonos javítást kér, ha eltér) |
| D2 kulcsőrzés | részben: jelszókezelő 2FA-val; a második kulcsőrző és a nyomtatott másolat nyitott |
| D3 e-mail | döntve: SMTP vagy Resend API, a kulcsot a Tulajdonos adja; a kulcs és a feladó-domain nyitott |
| D4 szívverés | döntve: a külső szívverés beállítva (nincs kipróbálva) |
| D5 jogi átnézés | **nyitott** |
| D6 könyvelő | döntve: a Tulajdonos intézi; a válaszok nyitottak |
| D7 támogatás | döntve: e-mail, később ticket-rendszer; cím és válaszidő nyitott |
| D8 hibafigyelés | döntve: alapból KI (a koordináló szál döntése a Tulajdonos megbízásából) |
| D9 fizetés | döntve: Stripe; a kulcsok nyitottak |
| D10 pilot bérlő | döntve: barátok, az adat megmarad (éles tesztidőszak) |
| D11 VPS | döntve: Hostman az éles (Hostman LTD, Ciprus; a szerver Németországban); Contabo és Hostinger nincs használatban; a pontos adatközpont nyitott |
| D12 domain | döntve: `vendolum.com`, Cloudflare, DNS only; a hozzáférés nyitott |
| D13 kiadás | döntve: `2.0.0-alpha.1`, címke csak a Tulajdonos jelére |
| D14 GitHub-hozzáférés | döntve: csak olvasási deploy kulcs + lejáró GHCR-token (a koordináló szál döntése) |
| D15 hatókör | döntve: minden modul éles módban, a számlázást és a készletezést is beleértve (eltér az ajánlástól); a D16 szűkíti: a pilot számlakiállítás nélkül indul |
| D16 pilot számlakiállítás nélkül | döntve (2026-12-10): a számlák a szolgáltató saját felületén készülnek, Stripe `BILLING_MODE=test`, Barát kód; a Billingo-élesítés a pilot első hetei elé kerül |
| D17 valódi visszaállítási próba (K-5) | döntve (2026-12-10): a pilot után, vállalt kockázat; az első pilot-hetek végéig kötelező |
| D18 részben teljesült rendelés lezárása | döntve (2026-12-11): B, külön „lezárás hiánnyal” művelet |
| D19 szállítólevélszám egyedisége | döntve (2026-12-11): B, szállítónként; ütközésnél figyelmeztetés, indokolt felülbírálással |
| D20 árváltoztatás értesítése | döntve (2026-12-14): 30 nap, e-mail, következő ciklus, díjmentes lemondás; az ÁSZF-záradék és a Resend feladó-domain nyitott |
| D21 meglévő előfizetések újraárazása (B11b) | döntve (2026-12-14): nem a pilotban, az első áremelés előtt, a D20-szal együtt |
| D22 korai ügyfél árgarancia | döntve (2026-12-14): 6 hónapos ablak, 12 hónap, csak a fizetett csomag ára; a szöveg jogi jóváhagyása nyitott |
| D23 ajánlói jutalom | döntve (2026-12-14): számlakredit, egy havi díj mindkét félnek, max. 12 hó; az adózás (D6) és a nyilvános szabályzat nyitott |
| D24 hiányzó adószám | döntve (2026-12-14): `review`, 90 nap, utána lejár |
| D25 öncsalás | döntve (2026-12-14): a pilot után; az ajánlói flag a pilotban ki |
| D26 zár megtartása lemondás után | döntve (2026-12-14): 30 nap |
| D27 ÁFA-kerekítés | döntve (2026-12-15): ÁFA-kulcsonként kerekítünk (a kulcs nettó összegére számolt ÁFA), nem soronként; a kód kész (Invoicing `DraftInvoices`, a kulcs ÁFÁját a kulcs sorai közt osztja szét); a `gross_total`-összevetés az adapteres próbáig (6b) kimarad; a könyvelői/jogi megerősítés a nyilvános indulás előtt kell, a pilotot nem érinti |
| D28 számla-megőrzés | döntve (2026-12-15): a platform saját számlái 13 év (beállítható), a bérlők számlái a szolgáltatás alatt + 90 nap export-ablak; a nálunk tárolt PDF elérhetőségi másolat; elv: a Számlázz.hu gyakorlata; a megvalósítás a Billingo-élesítés előtti szelet |
| D29 csomagszerkezet, árak, próba | döntve (2026-12-15): Üzlet 12 990 Ft, Prémium 24 990 Ft nettó/hó, Vállalati egyedi, éves = 10 hó, 30 napos próba, kiegészítők; az AI-keret előzetes (TD20 nyitott); 2026-12-13 kiegészítés: belépő csomag Kezdő / Starter 5 990 Ft (1 WooCommerce-csatorna, 1 felhasználó), számlázás minden csomagban (keretek 50/100/500); a csatorna-védelmek és a kannibalizációs szabályok javaslat (TD48–TD49); az árak a pilot előtt nem élesek, a kód nem változott |

## Mi blokkol mit

| Döntés | Blokkolja | Mikor kell |
|---|---|---|
| D1 külső S3 | a `compose.prod.yaml` indulását (`AWS_*` kötelező), a mentést, az első telepítést | az első telepítés előtt |
| D2 kulcsőrzés | az első telepítést (az `APP_KEY` nélküle nem kerülhet élesbe), a mentési kulcsokat | az első telepítés előtt |
| D3 SMTP | a **regisztrációt és belépést** (az `/app` `verified` mögött van, az e-mail-megerősítés levelet küld), a meghívót, a jelszó-visszaállítást | az első bérlő fiókja előtt |
| D11 VPS, D12 domain, D13 kiadás, D14 GitHub-hozzáférés | az első telepítést és a TLS-t | az első telepítés előtt |
| D15 pilot hatóköre | a flagek bekapcsolását, az onboardingot | az első bérlő előtt |
| D18 részben teljesült rendelés lezárása | döntve; a megvalósítás (a hiánnyal lezárás művelet) a `purchasing.orders` flag platformszintű bekapcsolása előtt kell, a pilot munkafolyamatát nem blokkolja | a `purchasing.orders` bekapcsolása előtt |
| D19 szállítólevélszám egyedisége | döntve; a megvalósítás (a figyelmeztetés és a felülbírálás) a beszállítói számla egyeztetése (PR4) előtt kell | a beszállítói számla egyeztetése előtt |
| D20 és D21 árváltoztatás | az **első áremelést** (az ÁSZF-záradék, a Resend feladó-domain és a B11b elkészülte előtt áremelés nem hirdethető); a pilotot nem | az első áremelés előtt |
| D22 árgarancia | a `billing.price-guarantee` flag bekapcsolását (jogi szöveg, az `early_customer_guarantee_until` beállítása: `ft:billing:price-lock:window`); a pilotot nem (a flag ki marad) | a flag bekapcsolása előtt |
| D23–D25 ajánlói program | a `billing.referrals` flag bekapcsolását (a nyilvános szabályzat, az adózás, az öncsalás-szabályok kódja: D25, a pilot után); a pilotot nem (a flag ki marad) | a flag bekapcsolása előtt |
| D27 ÁFA-kerekítés | a Billingo-számlaösszegek egyezésének adapteres igazolását (6b) és a könyvelői/jogi megerősítést a nyilvános indulás előtt; a pilotot nem (a pilot számlakiállítás nélkül indul, D16, és a Billingo `summary` a mérvadó) | a nyilvános indulás és az önálló online számlázás előtt |
| D28 számla-megőrzés | az élő Billingo-számlakiállítást és a platformszámlák kiállítását (életciklus-szabály/objektumzár, jogi tartás, export-ablak, törlés-audit); az ÁSZF megőrzési szövegét az első külső bérlő előtt | a Billingo-élesítés (go-live 6b) előtt |
| D29 csomagok és árak | a nyilvános indulást és a platform számlázás bekapcsolását (PlanSeeder, árjegyzék, Stripe-árak, 30 napos próba, új limitkulcsok, a számlázó funkció csomagbesorolása); a pilotot nem (Barát kód, árak nem élesek) | a nyilvános indulás előtt |
| D4 szívverés, D8 hibafigyelés | nem blokkol, de nélküle a pilot alatt kézi, napi ellenőrzés kell | a pilot első hete |
| D5 jogi átnézés | az **első külső** bérlőt (belső pilotnál tervezetként, tudomásul vétellel mehet) | az első külső ügyfél előtt |
| D6 könyvelő | az éles NAV-beküldést és a nyitó adatok modelljét; a sandbox-pilotot nem | az éles NAV előtt |
| D7 támogatás | a pilot visszajelzési csatornáját | a pilot első napja előtt |
| D9 fizetési szolgáltató | az éles fizetést; a pilotot **nem** (Barát kód, comped csomag, fizetés nélkül) | a pilot után |
| D10 pilot bérlő | az onboardingot és az Import-átállást | a pilot indulása előtt |

## D1. Külső S3: az alkalmazás fájljai és a mentés

- **Kérdés:** melyik szolgáltatásnál lesz (a) az alkalmazás objektumtára (`AWS_*`, a `s3` lemez) és (b) a mentések külső helye. A mentési helynek **más szolgáltatónál vagy más fiókban** kell lennie, mint az alkalmazás S3-jának ([`../backup.md`](../backup.md) 3. pont). A mentés a feltöltés előtt `age`-nel titkosított, így a mentési szolgáltató csak titkosított adatot lát.
- **Követelmények:** S3-kompatibilis API, path-style végpont, EU-régió (adatvédelem; a választás az adatfeldolgozók listájába kerül, lásd D5), az alkalmazás kulcsa csak a saját vödrére szóljon; a mentési vödörnél lehetőleg objektumzár vagy verziózás (zsarolóvírus ellen, [`../backup.md`](../backup.md) 4. pont, nincs kipróbálva).
- **Lehetőségek:**

| Lehetőség | Megjegyzés (ellenőrizendő) |
|---|---|
| Backblaze B2 (EU-régió) | S3-kompatibilis API, objektumzár támogatott, kedvező tárolási ár; a mentés jó jelöltje |
| Cloudflare R2 | S3-kompatibilis, nincs kimenő forgalmi díj; az objektumzár/verziózás támogatottságát a döntés előtt ellenőrizni kell; EU-joghatósági beállítás kell |
| Hetzner Object Storage | EU-s szolgáltató, S3-kompatibilis; az alkalmazás-fájlok jó jelöltje |
| AWS S3 (pl. `eu-central-1`) | a legérettebb (objektumzár, verziózás), de összetettebb jogosultság- és költségkezelés |
| A VPS szolgáltatójának saját tára | az alkalmazás-fájloknál elfogadható; a **mentésnél nem** (azonos szolgáltató, nem független) |

- **Ajánlás:** az alkalmazás-fájloknak és a mentésnek két különböző szolgáltatót választani. Mentés: Backblaze B2 EU-régióban, objektumzárral (ha a próbán működik); alkalmazás-fájlok: Hetzner Object Storage vagy Cloudflare R2. Mindkettőhöz külön, csak a saját vödörre szóló kulcspár. A kiválasztás után a mentés teljes próbája (B1–B11 a [`vps-acceptance.md`](vps-acceptance.md)-ben) lefuttatandó.
- **Döntés (2026-12-09, a Tulajdonos szóban, a koordináló szálnak):** a Tulajdonos „a Hetzner és a Hostman" szolgáltatót nevezte meg. A kiosztás a koordináló szál javaslata, **a Tulajdonos javítást kér, ha eltér**: a **mentés külső helye a Hetzner Object Storage**, az **alkalmazás fájljai (`s3` lemez, `AWS_*`) a Hostman S3-on**; a két szolgáltató és fiók különbözik, ezért a „más szolgáltató" feltétel teljesül. A mentési oldal részletei (konfigurációs változók, kipróbálásig ellenőrizendő pontok): [`backup-owner-decisions.md`](backup-owner-decisions.md) D1. A korábbi ajánlás (Backblaze B2 a mentésre) ezzel okafogyott.
- **Nincs kipróbálva:** valódi Hetzner vagy Hostman S3-on semmi (objektumzár, verziózás, path-style végpont, B1–B11). A kulcsokat a Tulajdonos adja át (lásd „Nyitott pontok").

## D2. `APP_KEY` és a mentési kulcsok őrzése

- **Kérdés:** hol és hogyan őrizzük azokat a titkokat, amelyek elvesztése adatvesztés. **Az `APP_KEY` nincs a mentésben**; nélküle a bérlői titkok (NAV, számlázó-kulcsok), a 2FA és az aláírt linkek olvashatatlanok ([`../app-key-rotation.md`](../app-key-rotation.md) 1. pont).
- **A védendő titkok:** `APP_KEY` és a kulcs-története (melyik kulcs mikortól), `PASSKEYS_USER_HANDLE_SECRET`, `BILLING_IDENTITY_KEY` (nem forgatható próba-adat elvesztése nélkül), a mentés offline helyreállító kulcsa (`backup-identity.txt`) és az aláírókulcs (`backup-signing.key`), a frissítő aláírókulcs (`UPDATE_REQUEST_SIGNING_KEY`), a DB- és Redis-jelszavak.
- **Lehetőségek:**

| Lehetőség | Előny | Hátrány |
|---|---|---|
| A) Jelszókezelő (2FA-val, két személy hozzáférésével) **és** kinyomtatott vagy hordozható, lezárt másolat egy másik fizikai helyen | a fiókvesztés és a hardvervesztés ellen is véd | két helyet kell karbantartani, a másolat a kulcsrotáció után elavul |
| B) Csak jelszókezelő | egyszerű | egyetlen fiók elvesztése vagy kompromittálása mindent érint |
| C) Hardveres kulcs (pl. biztonsági kulcs) a jelszókezelő védelmére + A) | erősebb védelem | több lépés, beszerzés |

- **Ajánlás:** A) – a mentés offline helyreállító kulcsa **ne** ugyanabban a tárban legyen, mint az `APP_KEY` (különben egy fiók kompromittálása a mentést és a kulcsot is viszi). Jelölj ki egy második kulcsőrzőt vészhelyzetre. A kulcs-történet naprakészen tartása kulcsrotációkor kötelező. A titok-leltár (melyik titok hol, ki fér hozzá) a PR4-ben készül el.
- **Döntés (2026-12-09):** jelszókezelő, **2FA-val**. A Tulajdonos szerint a felhasználó létrehozásakor a rendszer QR-kódot (TOTP) jelenít meg, ezzel kapcsolható a 2FA. Az ajánlás többi része (kinyomtatott vagy hordozható másolat másik helyen, **második kulcsőrző**, a mentés offline kulcsa ne ugyanabban a tárban legyen, mint az `APP_KEY`) **nincs eldöntve**, nyitott pont.
- **Megvalósítás (2026-12-10):** a TOTP 2FA a fiók biztonsági oldalán állítható be, QR-kóddal és kézi kulccsal; az új Tulajdonos regisztráció után közvetlenül a beállításra kerül, a meghívott tag sávot kap ([`../security/two-factor.md`](../security/two-factor.md)). Nincs kipróbálva valódi jelszókezelővel.

## D3. SMTP-szolgáltató és küldő cím

- **Kérdés:** melyik szolgáltatón át megy a rendszerlevél, és milyen címről. **Nélküle senki nem tud regisztrálni és belépni** (az e-mail megerősítése kötelező), a meghívó és a jelszó-visszaállítás sem működik; a meghívó-levél szinkron megy ki.
- **Lehetőségek:**

| Lehetőség | Megjegyzés (ellenőrizendő) |
|---|---|
| Tranzakciós levelező (pl. Amazon SES EU-régió, Postmark, Brevo, Mailgun EU-régió, Scaleway Transactional Email) | erre való: kézbesíthetőségi mérőszámok, visszapattanás-kezelés, DKIM; a pilot forgalma elenyésző |
| A saját postafiók SMTP-je (pl. Google Workspace, Microsoft 365) | küldési korlátok, nem tranzakciós célra; **nem ajánlott** |
| Saját levelezőszerver | karbantartási teher, kézbesíthetőségi kockázat; **nem ajánlott** |

- **Ajánlás:** tranzakciós szolgáltató EU-s adattárolással; küldő cím `noreply@vendolum.com` (a `MAIL_FROM_ADDRESS`), a `contact@zsoltacsai.com` marad a kapcsolattartó. A szolgáltató **adatfeldolgozó**: neve a `config/legal.php` `email.provider` értékébe és a DPA al-adatfeldolgozói listájába kerül (D5). A DNS-rekordok (SPF, DKIM, DMARC), a próbalevél és a meghívó végpontok közti próbája a PR4 e-mail útmutatójában lesz.
- **Döntés (2026-12-09):** SMTP vagy a **Resend** API; a kulcsot a Tulajdonos adja át a telepítéskor, és **soha nem kerül a tárba**, a naplóba, a jelentésbe vagy a chatbe (`app.env`, `0600`). A küldő cím és a feladó-domain nincs rögzítve (ajánlás: `noreply@vendolum.com`, SPF, DKIM, DMARC a D12 szerinti DNS-ben).
- **Megjegyzés a kódhoz (ellenőrizve a tárban):** a `config/mail.php` ismeri a `resend` szállítót, de a `resend/resend-php` csomag **nincs** a `composer.json`-ban (a `composer.lock` csak javaslatként említi). **Megoldva (2026-12-10):** a Resend szállító a Laravel HTTP kliensével készült (`app/Mail/Resend/`), új függőség nélkül; `MAIL_MAILER=resend` és `RESEND_API_KEY`; a telepítés, a DNS és a hibakezelés: [`email.md`](email.md). Valódi Resend-fiókkal nincs kipróbálva; a Resend SMTP-végpontja (`MAIL_MAILER=smtp`) továbbra is tartalék út.

## D4. Szívverés (dead man's switch) és riasztási csatorna

- **Kérdés:** a belső figyelő (`ft-monitor`) nem tud riasztani, ha maga a gép áll le. Kell egy **külső** szívverés-figyelő, és egy csatorna, ahol a Tulajdonos azonnal értesül ([`../monitoring.md`](../monitoring.md)).
- **Lehetőségek (szívverés):** hosted szívverés-szolgáltatás (pl. Healthchecks.io, Better Stack, Cronitor); saját üzemeltetésű figyelő (pl. Uptime Kuma) **csak a VPS-től független gépen** (ugyanazon a gépen értelmetlen).
- **Lehetőségek (riasztás):** webhook Slack- vagy Mattermost-kompatibilis csatornába (az `ft-alert-webhook` ilyet küld), e-mail, telefonos push; több csatorna együtt.
- **Ajánlás:** hosted szívverés-szolgáltatás a VPS-től független infrastruktúrán, a riasztás egy telefonra push-t küldő webhook-csatornába, e-mail tartalékkal. A ping-cím és a webhook-cím **titok** (`0600` fájl, nem kerül a tárba, a naplóba, a jelentésbe). A próbák: M2, M8 a [`vps-acceptance.md`](vps-acceptance.md)-ben.
- **Döntés (2026-12-09):** a külső szívverés **be van állítva** (a Tulajdonos közlése). A szolgáltató neve és a riasztási csatorna nincs megadva, a ping-cím titok marad. A beállítás működését az M2 és M8 átvételi próba igazolja ([`vps-acceptance.md`](vps-acceptance.md)); **ügynök nem ellenőrizte, nincs kipróbálva**.

## D5. Jogi átnézés

- **Kérdés:** mikor és milyen terjedelemben kerül ügyvédhez az ÁSZF, az adatkezelési tájékoztató, a DPA és a bérlői sablonok ([`../legal-review-questions.md`](../legal-review-questions.md): 5 szöveg, 16 kérdés), és mi a pilot jogi kerete addig.
- **Lehetőségek:**

| Lehetőség | Hatás |
|---|---|
| A) Teljes átnézés a pilot előtt | a `legal.reviewed` `true` lehet, a „tervezet” sáv eltűnik; a pilot később indul |
| B) **Belső vagy baráti pilot tervezetként**, a bérlő írásos tudomásul vételével; az átnézés az első külső ügyfél előtt | a pilot nem vár; a nyilvános szövegek „tervezet” sávval maradnak |
| C) Szakaszolt: előbb az ÁSZF, a tájékoztató és a DPA, a sablonok később | az első külső ügyfél a három szöveggel indulhat |

- **Ajánlás:** B a belső pilotra, C az első külső ügyfél előtt. Teendők a Tulajdonosnál ettől függetlenül: a `config/legal.php` helyőrzői (`provider.legal_name`, `.address`, `.tax_number`, `.registration`, `.phone`, `email.provider`, `invoicing.provider`) kitöltése; a `hosting.provider` (Hostman LTD, Ciprus, a D11 szerint), a `hosting.location` (`Németország`) és a `payment.provider` (`Stripe`, D9) 2026-12-10 óta kitöltve. A Hostman a bérlői személyes adatok tárolásánál adatfeldolgozó (al-adatfeldolgozó): a róla szóló **DPA hiányzik** (lásd „Nyitott pontok"), és a jogi átvilágítás része. **A `reviewed` kapcsoló fájlérték, nem környezeti változó**: átbillentése kiadás, és az elfogadási verziók léptetésével jár ([`../legal-review-questions.md`](../legal-review-questions.md) C. pont). A `ft:preflight` (PR2) a helyőrzőket és a kapcsolót jelzi.
- **Döntés:** **nincs meghozva**, a Tulajdonos a pontot nyitva hagyta (lásd „Nyitott pontok"). A kapcsolódó kényszer a D10 szerint: a pilot bérlők külső felek, ezért az **első meghívó előtt** kell a jogi átvilágítás és a `legal.reviewed` átbillentése (lásd „Kockázatok").

## D6. Könyvelői válaszok

- **Kérdés:** a könyvelő (a terv 25. F pontja: kijelölendő) válaszai három helyen várnak: (1) az éles eNyugta előtt a [`../modules/ReceiptData/production-checklist.md`](../modules/ReceiptData/production-checklist.md) „Nyitott könyvelői / NAV kérdések” (kerekítés, módosító bizonylat, napi összesítés, határidő; a 8/2025. (III. 31.) NGM rendelet hatályos szabálya); (2) a számviteli megőrzés ([`../legal-review-questions.md`](../legal-review-questions.md) 6–8. kérdés); (3) az Import: az Axel `Csoport` → kategória és az `AJT`/`KAH` megfeleltetés, valamint a nyitó számlák és ügyfélegyenlegek modellje (nincs célmodell, [`../modules/Import/details.md`](../modules/Import/details.md)).
- **Lehetőségek:** a könyvelő kijelölése és egy összevont kérdéslista kiküldése a pilot indulása előtt; vagy a pilot sandboxban, NAV-beküldés nélkül indul, a válaszok az éles NAV előtt jönnek.
- **Ajánlás:** a pilot **sandboxban** indul (ez a terv 26. pontja szerint is kötelező), a könyvelő kijelölése és a három kérdéslista kiküldése a pilot első hetében; az éles NAV-beküldés és a nyitó egyenlegek modellje a válaszokig nem készül.
- **Döntés (2026-12-09):** a könyvelővel a kapcsolatot **a Tulajdonos intézi**. A válaszok még nincsenek meg (módosító okirat napja, ÁFA-kerekítés, kerekítési különbözet, AJT/KAH jelölés: lásd „Nyitott pontok"), ezért az éles NAV-beküldés ezek előtt kockázat.

## D7. Támogatási csatorna és vállalt válaszidő

- **Kérdés:** hová írhat a pilot bérlő hibával vagy kéréssel, ki válaszol, és mit vállalunk.
- **Lehetőségek:** (A) közös postafiók (pl. `support@vendolum.com`; a domain levelezése kell); (B) privát GitHub-hibajegy a belső követéshez, a bérlő e-mailben ír; (C) telefon vagy üzenetküldő (nem követhető, nem ajánlott egyedüli csatornának).
- **Ajánlás:** A + B: a bérlő a postafiókba ír, a Tulajdonos a kategóriával és a hibahivatkozással privát hibajegyet nyit. A terv négy kategóriájához (adatvesztés, számlázási hiba, eladási hiba, kozmetikai) súlyosság és válaszidő-keret kell; javaslat: az első három „azonnal, a pilot idején munkaidőben a lehető leghamarabb”, a kozmetikai „a következő kiadási ciklusban”. A pontos vállalás a Tulajdonosé; a PR5 ezt dokumentálja és a hibaoldalon a címet (konfigurációból) megjeleníti.
- **Döntés (2026-12-09):** a támogatás **e-mailen** történik, később ticket-rendszer-integrációval. A postafiók címe és a vállalt válaszidő nincs rögzítve (ajánlás: `support@vendolum.com`; a domain levelezése a D3/D12 függvénye); a ticket-rendszer kiválasztása későbbi döntés.
- **Döntés (2026-12-12), a címről:** a támogatási cím `contact@vendolum.com` (a Tulajdonos döntése, az üzemeltetői szálon át közölve). A cím konfigurációból jön (`SUPPORT_EMAIL`), a postafiók létezését és a kézbesítést beállításkor ellenőrizni kell. A vállalt válaszidő és a munkaidő a [`../pilot/feedback.md`](../pilot/feedback.md) 4. pontjában **javaslat**, a Tulajdonos jóváhagyására vár.

## D8. Hibafigyelés a pilot alatt

- **Kérdés:** kapcsoljuk-e be az opcionális hibafigyelést ([`error-reporting.md`](error-reporting.md)), és hol fusson a fogadó.
- **Lehetőségek:** (A) nincs; napló és hibahivatkozás; (B) saját üzemeltetésű GlitchTip a VPS-től független gépen; (C) Sentry-protokollú SaaS EU-régióban (új adatfeldolgozó: D5, D1 szempontok).
- **Ajánlás:** a pilot első szakaszában A (egy bérlőnél a napló és a hibahivatkozás elég), az első külső ügyfél előtt B vagy C. A kimenő adat PII-szűrt, de a szűrés **mintaalapú, nem garancia**; a bekapcsolás előtt `ERROR_REPORTING_SAMPLE_RATE` és a jogi lista egyeztetendő.
- **Döntés (2026-12-09):** a Tulajdonos az orchestratorra bízta; a döntés: **A, a hibafigyelés alapból KI** (`ERROR_REPORTING_DSN` üres), a pilot alatt napló és hibahivatkozás. Az első külső ügyfél előtt újra kell nézni (B vagy C).

## D9. Fizetési szolgáltató és a `BILLING_MODE`

- **Kérdés:** melyik szolgáltató és melyik függőség. A terv 5. pontja a Stripe-ot és a PayPalt „döntve”-ként írja, a Billing B7 átadási bejegyzése viszont Stripe, SimplePay és Barion közötti, a Tulajdonos által még nem hozott döntésről szól: az ellentmondást a Tulajdonos oldja fel. A szolgáltató-függő B7–B11 szeletek erre várnak.
- **Ajánlás:** a pilot bérlők a terv 16. pontja szerint **Barát kóddal vagy comped csomaggal, fizetés nélkül** indulnak, ezért a döntés **nem blokkolja a pilotot**. A pilot alatt: `BILLING_MODE=test`, a `billing.checkout` flag KI; a `ft:preflight` (PR2) jelzi, ha a mód, a szolgáltató és a kulcsok nem egyeznek.
- **Döntés (2026-12-09):** a fizetési szolgáltató a **Stripe**. A Stripe-kulcsokat a Tulajdonos **még nem adta meg**. Ez feloldja a terv 5. pontja és a Billing B7 bejegyzése közti ellentmondást a szolgáltató tekintetében (a Stripe-ra szól); a PayPalról, a SimplePay-ről és a Barionról a döntés nem szólt. Éles fizetés a kulcsokig nem lehetséges: addig `BILLING_MODE=test`, a `billing.checkout` flag KI.

## D10. A pilot bérlő, az átállás és a mintafájlok

- **Kérdés:** ki a pilot bérlő, mikor megy át az 1.x-es boltja, és ki adja a mintafájlokat. A terv 26. pontja: egyetlen belső bérlő; az 1.x-en marad a bolt, amíg a 2.0 nem éri el a paritást; a két rendszer nem fut ugyanazon az adaton.
- **Teendők a Tulajdonosnál:** a bérlő és a felelős kijelölése; az átállás időpontja és a visszalépési feltétel (mikor marad vissza az 1.x-en); az 1.x-ből **anonimizált** exportfájlok (JutaSoft „Raktárkészlet lista”, Axel Pro termék export), amelyekre az Import profiljai épülnek; az Axel `Csoport` → kategória leképezés; döntés a nyitó egyenlegekről (nincs célmodell, ezért a pilot ügyfélnek előre jelezni kell, hogy ezek nem kerülnek át).
- **Ajánlás:** a pilot bérlő legyen az, akinek a készlet- és vevőadata a támogatott importtal átvihető; az átállás hétvégi vagy csendes napra essen, az 1.x-es rendszer leállítása előtt teljes Import-szárazfutással.
- **Döntés (2026-12-09):** a pilot bérlők **a Tulajdonos barátai**, és az adataik a pilot után **is megmaradnak**: a pilot gyakorlatilag **éles tesztidőszak**, nem eldobható adatokkal. Következmények: a bérlői adat éles adatként kezelendő (mentés, adatvédelem, nincs „pilot utáni törlés"), a bérlők külső felek (lásd „Kockázatok"), az 1.x-ről az átállásnál az Import-szárazfutás és a visszalépési feltétel a valódi adatra vonatkozik. A bérlők neve, a mintafájlok és az átállás időpontja nincs rögzítve.

## D11. VPS, a második CI-futtató és a hosting-szolgáltató neve

- **Kérdés:** a pilot VPS szolgáltatója és mérete végleges-e (a dokumentáció nem egységes: a terv, a pilot-ellenőrzőlista és a `config/legal.php` Contabót, a [`README.md`](README.md) és a [`../load-test.md`](../load-test.md) a Hostingert írja); mikor kerül sor a VPS-en futó második CI-futtató (`vendolum-docker-1`) eltávolítására.
- **Ajánlás:** a végleges szolgáltató nevét a jogi szövegek (`hosting.provider`, `hosting.location`) és a [`README.md`](README.md) is egységesen kövesse. A CI-futtató eltávolítása a [`go-live-checklist.md`](go-live-checklist.md) 2. pontja szerint **kötelező az élesítés előtt, de kiadás-napi lépés a Tulajdonos jelzésére**; ez a munka nem érint futtatót, nem töröl Docker-adatot.
- **Döntés (2026-12-09):** a **Contabo és a Hostinger nincs használatban**; az éles VPS-szolgáltató a **Hostman**. A VPS-en futó második CI-futtatót (`vendolum-docker-1`) **csak az élesítés napján** távolítjuk el, a [`go-live-checklist.md`](go-live-checklist.md) 2. pontja szerint, a Tulajdonos jelzésére. A Hostman adatai (a hostman.com/legal Privacy Policy és Terms of Service, 2026-06-09-i verzió alapján, a Tulajdonos és a koordináló szál közlése; ügynök nem ellenőrizte a forrást): jogi név **Hostman LTD** (a ToS-ben Hostman, LTD), Ciprus, székhely 28 Oktovriou, 367, Mediterranean Court, Floor 1, Office A5, 3107, Limassol, Cyprus; cégjegyzékszám HE446237; kapcsolat info@hostman.com, DPO: dpo@hostman.com; irányadó jog: ciprusi. A Tulajdonos a **németországi szervert** használja, így az adatok tárolási helye **Németország (EGT)**; a város/adatközpont a nyilvános jogi oldalakon nincs megadva, ezért „Németország” szinten szerepel, a pontos telephely nyitott pont. A `config/legal.php` `hosting.provider` és `hosting.location` ezek szerint van kitöltve (2026-12-10); a `pilot-install-checklist.md`, a `legal-todo.md` és a `legal-review-questions.md` igazítva. **Még a Contabót említi** a terv (a tárbeli példány mérvadó, külön `docs:` commitban igazítandó) és a `load-test.md` (a 0.9 mérés méretezési táblája és megjegyzései, mérési előzmény).

## D12. Domain, DNS és gazdanév

- **Kérdés:** a `vendolum.com` regisztrálva és kezelhető-e, ki a DNS-szolgáltató, és milyen gazdanéven fut a pilot (a [`go-live-checklist.md`](go-live-checklist.md) a `vendolum.com`-ot írja).
- **Ajánlás:** a DNS-szolgáltatónál A-rekord a VPS-re (DNS only, nincs proxy), CAA `letsencrypt.org`, SPF, DKIM, DMARC (D3 szerint), nincs AAAA ([`go-live-checklist.md`](go-live-checklist.md) 1. pont, [`tls.md`](tls.md)).
- **Döntés (2026-12-09):** a domain a **`vendolum.com`**, a DNS a **Cloudflare**-nél: **DNS only, A-rekord a VPS-re, proxy nélkül** (nincs AAAA; a CAA, SPF, DKIM, DMARC a [`go-live-checklist.md`](go-live-checklist.md) és a [`tls.md`](tls.md) szerint). A pilot pontos gazdaneve nincs megadva; a domain- és DNS-hozzáférés még nincs átadva (lásd „Nyitott pontok"). Valódi DNS-sel és CA-val **nincs kipróbálva**.

## D13. Kiadás ütemezése és verzió

- **Kérdés:** mikor és milyen címkével készül az első kiadás. A dokumentáció ellentmondó: a terv és a [`../pilot-install-checklist.md`](../pilot-install-checklist.md) R1 pontja a belső pilotnak `2.0.0-alpha.N` címkét ír, ugyanott a 1. pont záró sora az első kiadást `v2.0.0`-nak nevezi.
- **Ajánlás:** a belső pilot `2.0.0-alpha.1`-gyel indul (a terv 25. G pontja); a `v2.0.0` a 3–8. szakasz után. **Kiadás, címke és élesítés csak a Tulajdonos jelzésére készül.**
- **Döntés (2026-12-09):** a belső pilot **`2.0.0-alpha.1`**. **Kiadás, címke (tag) és élesítés csak a Tulajdonos jelére készül**; a részletek (a címke időzítése, a `v2.0.0` jelentése) a Tulajdonos megbízásából az orchestratorra vannak bízva. Az első éles kiadás időzítése nyitott pont.

## D14. GitHub-hozzáférés a VPS-hez

- **Kérdés:** a tár privát; a gazdagépnek olvasási jog kell a projektfájlokhoz és a GHCR-hez ([`install.md`](install.md) 1. pont).
- **Lehetőségek:** csak olvasási jogú deploy kulcs a tárhoz + külön csak olvasási (`read:packages`) token a GHCR-hez; vagy egyetlen finomhangolt token.
- **Ajánlás:** csak olvasási deploy kulcs és külön, lejárati idővel ellátott GHCR-token, a lejárat naptári emlékeztetővel; a tokenek nem kerülnek a tárba, a naplóba vagy a jelentésbe.
- **Döntés (2026-12-09):** a Tulajdonos az orchestratorra bízta; a döntés az ajánlás: **csak olvasási jogú deploy kulcs** a tárhoz és **külön, lejárattal ellátott, csak olvasási GHCR-token** (a lejárat naptári emlékeztetővel). A kulcsot és a tokent ügynök nem hozza létre; a Tulajdonos hozza létre és adja át a telepítéskor, a tárba, a naplóba és a jelentésbe nem kerülnek.

## D15. A pilot hatóköre: modulok és flagek

- **Kérdés:** a pilot bérlő mely modulokat használja, és mely flagek kapcsolódnak be platformszinten. A flag alapból KI, a bekapcsolás külön tulajdonosi lépés ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4. pont); a `core.invitations` platformszintű bekapcsolása az éles, valódi SMTP-s végigkattintás után.
- **Ajánlás (javaslat, nem döntés):** Core (meghívók, tagok, beállítások), Catalog, Inventory, Import, POS; a számlázás és az eNyugta kizárólag sandboxban/tesztmódban; a Billing a Barát kóddal vagy comped csomaggal, fizetés nélkül; az éles NAV-beküldés, a Billingo és a `billing.checkout` KI.
- **Döntés (2026-12-09):** a pilot **hatóköre minden modul, éles módban, a számlázást és a készletezést is beleértve**. Ez **eltér az ajánlástól** (számlázás és eNyugta sandboxban, éles NAV-beküldés KI). A döntés nem írja felül az `AGENTS.md` production-first szabályát: a flagek továbbra is alapból KI vannak, a bekapcsolás külön tulajdonosi lépés ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4. pont), és a külső rendszerek (NAV, Számlázz.hu, Billingo) csak a tesztek igazolása után mennek élesbe. Az éles NAV-beküldésnek a D6 válaszai a feltételei (lásd „Kockázatok"). **A D16 (2026-12-10) szűkíti:** a pilot számlakiállítás nélkül indul.

## D16. A pilot számlakiállítás nélkül indul

- **Kérdés:** a D15 szerint a számlázás is éles lehet; kell-e a pilot első napjától valódi számlakiállítás a platformon.
- **Döntés (2026-12-10, a Tulajdonos a koordináló szálon át):** a **pilot (belső, barát bérlők) számlakiállítás nélkül indul**: a számlák a **szolgáltató saját felületén** készülnek; a Stripe `BILLING_MODE=test` (vagy a `billing.checkout` flag KI); a bérlők **Barát kóddal** kapnak csomagot. A **Billingo-élesítés** (K-1, kapcsoló, sztornó/módosító számla) a **pilot első hetei elé kerül a fejlesztési sorba**.
- **Következmények:** a D15 „éles számlázás" szándéka a Billingo-élesítésig nem lép életbe; az éles NAV-beküldés és a Billingo kapcsolója a pilot indulásakor KI. A pilot indulásának feltételei a [`go-live-checklist.md`](go-live-checklist.md) „Pilot-feltételek" szakaszában vannak (valódi mentés és `ft-backup drill` jegyzőkönyvvel az éles adat előtt, `ft:preflight --strict`, jogi helyőrzők). A Billingo-élesítés ütemezése a fejlesztési sorrend része, nincs kipróbálva.

## D17. A valódi visszaállítási próba (K-5) a pilot után

- **Kérdés:** az első bérlői adat előtt kötelező-e a valódi mentés és az `ft-backup drill` az éles gépen, a valódi külső tárolón, jegyzőkönyvvel (K-5).
- **Döntés (2026-12-10, a Tulajdonos a koordináló szálon át):** a K-5 **csak a pilot után** készül. **Vállalt kockázat:** a pilot adatai mentve vannak (Hetzner Object Storage), de a valódi restore-próba még nem futott; **az első pilot-hetek végéig kötelező**. A [`go-live-checklist.md`](go-live-checklist.md) 7. pontja ezt nem feltételként, hanem „pilot után, vállalt kockázat” tételként tartalmazza; a kockázat a „Kockázatok” szakaszban is szerepel.
- **Ami ettől még teljesül:** a mentés fut (időzítők, külső tár), az `ft-backup-report` ítélete figyelhető. **Nincs kipróbálva** éles gépen és valódi külső tárolón; a D1 próbái (B1–B11) ugyanígy a pilot utánra tolódnak.

## D18. Részben teljesült beszerzési rendelés: a hiányzó rész lezárása

- **Kérdés:** mi legyen a `partially_received` rendeléssel, ha a beszállító a hátralévő mennyiséget már nem szállítja. Most a rendelés csak `received` felé léphet (a teljes mennyiség beérkezése után), a lemondás tiltott (`invalid_order_transition`); a rendelés így örökre nyitva maradhat. **Ügynök ezt nem döntötte el; a Tulajdonos döntött (lent), a viselkedés a megvalósításig változatlan.**
- **Hatás:** a készletre nincs (a már átvett rész a bevételezési bizonylatokon és a készletben marad); a beszállítói számla egyeztetésére (PR4) igen: a számla az átvett mennyiségre szól, a lezárás módja dönti el, mihez képest van „hiány”.

| Lehetőség | Hatás |
|---|---|
| A) Nincs lezárás: a rendelés `partially_received` marad, amíg a hiány meg nem érkezik (a mai viselkedés) | egyszerű, de a lista „nyitott” rendelésekkel telik, a hiányt kézzel kell követni |
| B) Külön művelet: „lezárás hiánnyal” (a `partially_received` → új végállapot, kötelező indokkal, auditálva; a tételek `received_quantity` értéke marad, a hiány a rendelés és a tétel különbsége) | a rendelés lezárul, és látszik, hogy részben teljesült; új állapotot és eseményt igényel (additív) |
| C) A `partially_received` rendelés lemondható (`cancelled`); a már átvett rész a bizonylatokon marad | kevés kód, de a „lemondott” állapot elfedi, hogy volt átvétel; a riportokban és az egyeztetésben félrevezető lehet |

- **Ajánlás (javaslat, nem döntés):** B. A lemondás és a hiányos teljesítés lezárása különbözik, a riport és a számla-egyeztetés mindkettőt külön kezelné.
- **Döntés (2026-12-11, a Tulajdonos a koordináló szálon át):** **B**. Külön „lezárás hiánnyal” művelet: az átvett mennyiség marad (bizonylatok, készlet), a hiányzó rész lemondottnak számít; a művelet jogosultsághoz kötött (`purchasing.orders.close`), kötelező indoklással és naplózással. A `partially_received` rendelés lemondása (C) **nem** lett engedélyezve, a lemondás továbbra is csak piszkozatra és megrendelt (még át nem vett) rendelésre áll.
- **Megvalósítás:** [`../modules/Purchasing/details.md`](../modules/Purchasing/details.md), „Hiánnyal lezárás és szállítólevélszám-ellenőrzés” (új végállapot `closed_short`, `closed_at`/`closed_by`/`close_reason`, `PurchaseOrderChanged::CLOSED_SHORT`).

## D19. A szállítólevélszám egyedisége

- **Kérdés:** kell-e egyediségi szabály a bevételezés `delivery_note_number` mezőjére (ugyanaz a szám kétszer ne szerepeljen). Most a mező szabad szöveg (legfeljebb 64 karakter), **nincs egyediségi szabály**; a kettős rögzítést az idempotencia-kulcs védi, a szállítólevélszám szerinti ellenőrzést **nem**. **Ügynök ezt nem döntötte el, szabályt nem vezettem be.**
- **Hatás:** ugyanazt a szállítólevelet két külön kulccsal kétszer is be lehet vételezni (dupla készlet); a beszállítói számla egyeztetése (PR4) a szállítólevélszámra támaszkodhat.

| Lehetőség | Hatás |
|---|---|
| A) Nincs szabály (a mai viselkedés) | egyszerű; a duplikátumot csak a kezelő veszi észre |
| B) Szállítónként egyedi (`supplier_id` + normalizált szám, bérlőn belül): ismétlődésnél 422 vagy figyelmeztetés | a leggyakoribb valós hiba (dupla bevételezés) kiszűrhető; a számok szállítónként ismétlődhetnek, a szám nélküli átvétel (nincs `supplier_id` vagy szám) kivétel; az adatbázis-szintű egyediség az anonimizálás utáni `null`-ok miatt részleges indexet igényel |
| C) Bérlőn belül globálisan egyedi | egyszerűbb, de két szállító azonos számot adhat, ami hamis elutasítás |

- **Ajánlás (javaslat, nem döntés):** B, kezdetben figyelmeztetéssel (a kezelő megerősítheti), az egyeztetés (PR4) előtt.
- **Döntés (2026-12-11, a Tulajdonos a koordináló szálon át):** **B**. A szállítólevélszám **beszállítónként** egyedi: ha ugyanannál a beszállítónál már van ilyen számú bevételezés, az ütközés először csak **figyelmeztetés**, a konkrét ütköző bevételezés megjelölésével. **Kemény tiltás nincs**; a kezelő tudatosan felülbírálhatja, indoklással, naplózva. Más beszállítóval való egyezés nem ütközés. (A Tulajdonos a bérlőn belüli egyediséget, C, mérlegelés után elvetette: két beszállító használhat azonos számot, az hamis ütközés lenne.) A szám nélküli vagy beszállító nélküli átvétel kivétel, nem ellenőrzött.
- **Megvalósítás:** [`../modules/Purchasing/details.md`](../modules/Purchasing/details.md), „Hiánnyal lezárás és szállítólevélszám-ellenőrzés” (`delivery_note_conflict` figyelmeztetés, `delivery_note_override_reason`, audit).

## D20. Árváltoztatás értesítése a meglévő előfizetőknek

- **Kérdés:** hogyan és mikorra kell értesíteni a meglévő előfizetőket egy áremelésről (a Billing B11 szelete az értesítést nem valósítja meg, lásd [`../modules/Billing/details.md`](../modules/Billing/details.md) B11).
- **Döntés (2026-12-14, a Tulajdonos a koordináló szálon át; a koordináló javaslatai elfogadva):** az áremelésről **e-mail megy a számlázási kapcsolattartónak és a Tulajdonosnak, legalább 30 nappal a hatálybalépés előtt**; az új ár **csak a következő számlázási ciklustól** él; az előfizető az értesítéstől az új ár hatályba lépéséig **díjmentesen lemondhat**.
- **Előfeltételek (nyitottak, a Tulajdonosnál):** az **ÁSZF módosítási záradéka** (jogi átnézés, D5) és a **Resend feladó-domain DNS-beállítása** (D3, D12: SPF, DKIM, DMARC), mert az értesítés a nem megbízható kézbesítésű levelezésre nem építhető.
- **Hatás:** nincs a pilotra; az első tényleges áremelés előtt kell (D21).

## D21. A meglévő előfizetések újraárazása (B11b)

- **Kérdés:** mikor készüljön el a meglévő szolgáltatói (Stripe) előfizetések újraárazása (a Stripe-előfizetések `price_data`-ja az indításkor rögzül, az árváltozás ma nem érinti őket).
- **Döntés (2026-12-14, a Tulajdonos a koordináló szálon át):** **nem a pilotban**; csak az **első tényleges áremelés előtt**, a D20 értesítéssel együtt (egy szelet: ütemezés, értesítés, újraárazás a ciklus fordulóján, a zárolt bérlők kivételével).
- **Hatás:** a pilot és az első fizetős időszak árváltoztatás nélkül megy; az áremelés tilos, amíg a B11b nincs kész.

## D22. Korai ügyfél árgarancia

- **Kérdés:** kik kapnak árzárat, meddig tart, és mire vonatkozik (a Billing B11 `billing.price-guarantee` flagje mögötti szabály).
- **Döntés (2026-12-14, a Tulajdonos a koordináló szálon át):**
  - **Jogosult:** minden bérlő, aki az ablak alatt indítja az **első ÉLŐ fizetését** (teszt módú fizetés nem számít). A Barát / comped bérlő nem kap zárat, amíg nem fizet.
  - **Ablak:** a pilot indulásától **6 hónap** (platform-beállítás: `early_customer_guarantee_until`; **a pilot indulásakor kell beállítani**, addig nincs automatikus zár).
  - **Hossz:** **12 hónap az első élő fizetéstől.**
  - **Tárgy:** **csak a fizetett csomag ára**; a csomagváltásra és a kiegészítőkre a zár nem vonatkozik.
  - **Szöveg (tervezet, jogi jóváhagyás kell):** „Az első élő fizetésed napjától 12 hónapig a fizetett csomagod ára nem emelkedik…” A végleges szöveg jóváhagyása a D5 hatókörébe tartozik; jóváhagyás nélkül a flag nem kapcsolható be.
- **Hatás:** a pilotban a `billing.price-guarantee` flag **ki marad**. **Megvalósítva (2026-12-15):** a zár csak a fizetett csomag sorát köti (a csomaghoz kötött, `plan_slug`); a csomagváltás, más csomag és a kiegészítők az aktuális árjegyzékből árazódnak, a csomagváltás után a zár hatása megszűnik; a ciklusváltás zárolt marad. Az ablak beállítása: `ft:billing:price-lock:window`.

## D23. Ajánlói jutalom

- **Kérdés:** a jutalom formája, mértéke és szabályai (a Billing B11 `billing.referrals` flagje, ma csak `pending` rögzül).
- **Döntés (2026-12-14, a Tulajdonos a koordináló szálon át):**
  - **Forma:** **számlakredit (nem pénz)**; **egy havi csomagdíj mindkét félnek**, az ajánlott **első (élő) fizetése után**; ajánlónként **legfeljebb 12 havi kredit**.
  - **Szabályzat:** nyilvános játékszabály (a bérlői oldalról és a weboldalról elérhető); a jutalom jóváírása **továbbra is kézi**; az **adózási kezelés a könyvelő döntése** (D6).
  - A Barát / comped bérlő nem ajánlhat és nem kaphat jutalmat, amíg nem fizet.
- **Hatás:** a pilotban a `billing.referrals` flag **ki marad**. **Megvalósítva (2026-12-15):** a jutalom egy havi csomagdíj mindkét félnek (`pending`), ajánlónként legfeljebb 12 hó (`capped`), a Barát / comped és a nem fizető ajánló kizárva (`referrer_not_paying` review, a comped nem kap kódot), a kézi jóváírás jelölése: `ft:billing:referrals:credit`. Nyitott: a nyilvános játékszabály szövege és az adózás.

## D24. Hiányzó adószám az ajánlásnál

- **Kérdés:** mi történik, ha az ajánló vagy az ajánlott adószáma hiányzik a minősítéskor.
- **Döntés (2026-12-14, a Tulajdonos a koordináló szálon át):** a minősítés `review` státuszba kerül; **jutalom nem jár, amíg mindkét fél meg nem adja az adószámát**; az újraminősítés (`ft:billing:referrals:review --requalify`) az **első fizetés utáni 90 napon belül** lehetséges, **utána az ajánlás lejár** (nem jár jutalom).
- **Hatás:** **megvalósítva (2026-12-15):** az első sikeres élő fizetéstől 90 nap után a `--requalify` az ajánlást lejárttá (`rejected`, `review_expired`) teszi.

## D25. Öncsalás elleni szabályok

- **Kérdés:** milyen védelem kell az ajánlói jutalom visszaélései ellen (saját magunk ajánlása több bérlővel).
- **Döntés (2026-12-14, a Tulajdonos a koordináló szálon át):** kizárás, ha **ugyanaz a felhasználó vagy e-mail-tulajdonos két bérlőn** szerepel; az **ajánló fizető, élő előfizetésű** legyen; az **ajánlott bérlő legalább 7 napos** legyen az első fizetésig; a **gyanús eset `review`, nem elutasítás**. Ez **a pilot után** készül; az ajánlói flag a pilotban amúgy is ki marad.
- **Hatás:** a mai kód csak a saját kódot és az azonos adószámot (első 8 jegy) zárja ki; a többi szabály követő munka a `billing.referrals` bekapcsolása előtt.

## D26. Az árzár megtartása lemondás után

- **Kérdés:** meddig marad meg a zár, ha a bérlő lemondja az előfizetést.
- **Döntés (2026-12-14, a Tulajdonos a koordináló szálon át):** **30 nap** a lemondás után, utána az aktuális ár (a 30 napon belüli újraaktiválás megtartja a zárat).
- **Hatás:** megegyezik a mai kóddal (`PriceLockManager::REACTIVATION_DAYS`).

## D27. ÁFA-kerekítés: ÁFA-kulcsonként, nem soronként

- **Kérdés:** a számla ÁFA-ját soronként kerekítsük és adjuk össze (a mai kód), vagy ÁFA-kulcsonként a kulcs nettó összegére számolva (a Billingo módja).
- **Döntés (2026-12-15, a Tulajdonos a koordináló szálon át):** **ÁFA-kulcsonként kerekítünk**: az ÁFA a kulcshoz tartozó sorok nettó összegéből készül, egyszer kerekítve. Indok: a szoftver önálló online számlázóként is működni fog, és a Billingo is így kerekít, így a két oldal összege egyezik.
- **Mérés (2026-12-11, Billingo próbafiók, nyers API):** 3 × 5 Ft, 27%: a mi soronkénti kerekítésünk nettó 15, ÁFA 3, bruttó 18; a Billingo nettó 15, ÁFA 4, bruttó 19. Ez a kód elfogadási tesztje a későbbi szeleten.
- **Hatás (megvalósítva, 2026-12-15):** a `DraftInvoices` a kulcs (`vat_rate_bp` + `vat_rate_code`) ÁFÁját a kulcs nettó összegéből számolja és egyszer kerekíti, majd a kulcs sorai közt legnagyobb maradék módszerrel osztja szét, így a sorokon a nettó + ÁFA = bruttó és a számla összege = a sorok összege marad (a Billingo-leképezés, a modellek, a riport és a privát API változatlan). A sorszintű ÁFA elosztott érték, a számla végösszege a mérvadó. A POS-nyugta (`Pos`) és a beszerzés (`Purchasing`) számításához nem nyúltunk (nem számlák; a nyugta-kerekítés a könyvelői kérdések között van). A Billingo `gross_total` összevetése az adapterben az adapteres próbáig kimarad. A pilot számlakiállítás nélkül indul (D16), ezért nem érinti.
- **Nyitott:** a könyvelői/jogi megerősítés (a D6 „ÁFA-kerekítés” kérdése) a nyilvános indulás előtt; a pilotot nem blokkolja.

## D28. Számla-megőrzés: a platform saját számlái és a bérlők számlái

- **Kérdés:** meddig és milyen szabállyal őrizzük a kiállított számlák PDF-jét, és mi történik velük a szerződés megszűnése után.
- **Állandó elv (a Tulajdonostól, 2026-12-15):** a számlázással kapcsolatos döntéseket a **Számlázz.hu gyakorlata** szerint hozzuk (megőrzés 13 év, 3 hónapos törlési ablak, mezők, külföldi pénznem kezelése stb.); ahol a Számlázz.hu gyakorlata nem derül ki, azt jelezni kell: **mérni vagy megkérdezni kell**, nem találgatunk.
- **Döntés (2026-12-15, a Tulajdonos a koordináló szálon át):**
  1. **A platform saját számlái** (mi vagyunk a kiállító): a PDF megőrzése **beállítható érték, alapértéke 13 év** a kiállítástól. Törlés csak a lejárat után, „jogi tartás” jelölés nélkül, naplózva. A számlaadat (szám, összeg, ÁFA, dátum) a főkönyvi rekordban marad, a PDF hash-e megmarad.
  2. **A bérlők számlái** (a bérlő a kiállító): a tárolás a szolgáltatás futása alatt garantált; a szerződés megszűnése után **90 napos export-ablak**, utána törlés. Az ÁSZF-ben szerepeljen, hogy a megőrzési kötelezettség a **bérlőé**, hogy az export mentése ajánlott, és hogy a bérlő a saját számlázó-szolgáltatójánál (Billingo, Számlázz.hu) **maga felel a szerződéséért és a megőrzésért**.
  3. **A nálunk tárolt PDF elérhetőségi másolat, nem szabályos archiválás** (1/2018. (VI. 29.) ITM rendelet); a szabályos archiválás a kiállító szolgáltatónál és a bérlőnél van.
- **A szolgáltatói feltételek nem a mieink (a Tulajdonos pontosítása, 2026-12-15):** a Billingóval és a Számlázz.hu-val az **ügyfél (a bérlő)** áll szerződéses kapcsolatban, a számlázó-fiók az övé; a szolgáltatók megőrzési és megszűnési feltételeit és az ezekre vonatkozó kérdéseket **nem mi tisztázzuk, a szolgáltatók felé kérdést nem küldünk**. A bérlői tájékoztatásban (ÁSZF, onboarding) szerepel, hogy a bérlő a saját számlázó-szolgáltatójánál **maga felel a szerződéséért és a megőrzésért**.
- **Forrás (nyilvános ÁSZF, 2026-12-15-én olvasva):** a Számlázz.hu ÁSZF (hatály: 2025. június 2.) 4.2.10. és 4.3. pontja: a számlákat legfeljebb a kiállítástól számított 13 évig őrzi, de nem tovább, mint a számlázófiók megszűnéséig; a törlés után egyszer, legfeljebb 3 hónapon belül visszaállítja a fiókot mentésre; a megőrzési kötelezettség a kiállítóé. Ez adja a 13 év és a 3 hónapos ablak elvét. A Billingo nyilvános ÁSZF-je is 13 évet említ, de a tárolást nem ITM-rendelet szerinti archiválásnak minősíti; ennél többet nem vizsgálunk.
- **Rövid megjegyzés:** a platformszámláknál (mi vagyunk a kiállító) ezért **nem támaszkodunk a szolgáltatói tárolásra**: a saját másolatunk marad.
- **Nem derült ki (mérni vagy megkérdezni kell, a mi oldalunkról):** a Számlázz.hu ÁFA-kerekítési módja (soronként vagy kulcsonként) és a külföldi pénznem kezelése: az ÁSZF nem tartalmazza; mérhető egy Számlázz.hu próbafiókon (nincs Számlázz.hu-kulcs) vagy a könyvelő erősítheti meg (a D27-tel együtt).
- **Hatás (részben megvalósítva, 2026-12-16):** a platform-bérlő (`INVOICING_PLATFORM_TENANT_ID`) számláinál kész a beállítható megőrzési idő (`INVOICING_PLATFORM_RETENTION_YEARS`, alap 13), a vevő-pillanatkép 13 éves megtartása, a lejárat utáni naplózott PDF-törlés (`ft:invoicing:prune-pdfs`) és a jogi tartás (`ft:invoicing:legal-hold`). Kész (2026-12-17): a platform-bérlő PDF-jei külön S3-előtagon és egy alapból kikapcsolt objektumzár-hook (valódi S3-on nem kipróbált, a szolgáltatótól függ). Kész (2026-12-18): a bérlői számlák PDF-je a törlés végrehajtása után 90 napig megmarad, utána naplózottan törlődik; az ablakban üzemeltetői export (ZIP + manifest), a számlakönyv a bérlői adatexportban. Hátra: az ÁSZF-szöveg; a bérlői PDF-ek életciklus-szabálya, objektumzár és export-ablak **még nincs**; a megvalósítás a Billingo élesítése előtti szelet ([`../modules/Invoicing/details.md`](../modules/Invoicing/details.md), „Számla-megőrzés”). A pilotot nem blokkolja (számlakiállítás nélkül indul, D16).

## D29. Csomagszerkezet, árak és a próbaidőszak

- **Kérdés:** milyen csomagok, limitek, árak és kiegészítők legyenek a nyilvános indulástól (a Billing csomagtáblája; a Channels TD5 „csomagbesorolás és korlát” és a TD20 „AI-keret és -ár” kérdésére is válasz).
- **Döntés (2026-12-15, a Tulajdonos a koordináló szálon át; forrása a 2026-12-12-i piackutatás, a versenytárs-jelentés, a gyenge vagy ellenőrizetlen részek ott jelölve):**
  1. **Üzlet:** **12 990 Ft/hó nettó** (+27% ÁFA; kb. 35 €). Limit: 3 felhasználó, 1 500 tétel, 1 000 rendelés/hó, 1 telephely, 1 WooCommerce-csatorna, 100 AI-kérés/hó. Tartalom: készlet, beszerzés, értékesítés, számlázás-összekötés.
  2. **Prémium:** **24 990 Ft/hó nettó** (+27% ÁFA; kb. 68 €). Limit: 10 felhasználó, korlátlan tétel, 5 000 rendelés/hó, 3 telephely, 3 csatorna, 500 AI-kérés/hó. Tartalom: az Üzlet + **Gyártás** (BOM, megrendelés, befejezés, költség) + prioritásos támogatás.
  3. **Vállalati:** egyedi ajánlat (SLA), nincs listaár.
  4. **Barát (comped):** marad belső, nem fizető csomag; nem ajánlhat és nem kap jutalmat (D23).
  5. **Éves fizetés:** 2 hónap ingyen (kb. 17%): az éves díj a havi díj 10-szerese (Üzlet 129 900 Ft, Prémium 249 900 Ft nettó; a végleges kerekítés az árjegyzék feltöltésekor dől el). **A nettó ár az elsődleges, a bruttó (nettó × 1,27, egész forintra kerekítve) tájékoztató:** Üzlet 16 497 Ft/hó (éves 164 973 Ft), Prémium 31 737 Ft/hó (éves 317 373 Ft); a részletes bruttó táblázat a `details.md`-ben.
  6. **Nincs végleges ingyenes csomag induláskor: 30 napos PRÓBA** (a mai 14 nap helyett).
  7. **Kiegészítők (havi, nettó):** Gyártás az Üzlet csomaghoz 6 990 Ft; extra csatorna/csatlakozó 2 990 Ft; extra felhasználó 2 490 Ft; extra telephely 2 990 Ft; AI-csomag (+1 000 kérés) 4 990 Ft.
  8. **Az AI-kvóta, -keret és -ár előzetes, nem végleges:** a modellszolgáltató és a költség nyitott (Channels TD20); csak forrással igazolt költségre alapozva véglegesíthető.
  9. **A platform saját számlázóként is működik** (országmodulokkal; a NAV Online Számla csak a magyar modulban, az USA/általános profilban helyi PDF bizonylat, letölthető és e-mailben kiküldhető). **Csomagbesorolás (2026-12-13, Tulajdonos):** a számlázás minden csomagban benne van, csomagonként havi keretekkel (Kezdő 50 számla + 50 levél, Üzlet 100 + 100, Prémium 500 + 500; TD24, TD39). Részletek: [`../modules/Billing/details.md`](../modules/Billing/details.md) „Csomagszerkezet és árak”.
- **2026-12-13 kiegészítés (Tulajdonos):** belépő csomag **Kezdő / Starter** (`starter`) 5 990 Ft/hó nettó: 1 kassza, 1 telephely, **1 WooCommerce-csatorna**, 100 rendelés/hó (lágy), nincs AI (TD50), 2 GB; a régi `start` sor nem publikus marad (TD46). Próba 30 nap Üzlet-szinten (TD43). Az ár ellenőrzése az első 10–20 pilot ügyfélnél, a csatorna-támogatási percek külön mérésével (TD44). 1 felhasználó fix (TD49); a csatorna-védelmek (TD48) és az Üzlet-ajánlás (80%) döntve; a számlázási háttér indulásnál a saját számlázó (TD45, kockázattal); a több pénznemű árak (TD47: EUR, GBP, USD) előzetesek, nem élők; az ÁFA külföldön (TD51) nyitott. Részletek és nyitott pontok: [`../modules/Billing/plan-business-package.md`](../modules/Billing/plan-business-package.md).
- **A pilotban nem él:** az árak a pilot előtt **nem élesek** (a platform számlázás és a `billing.checkout` KI; a pilot Barát kóddal megy, D16); a `PlanSeeder`, az árjegyzék és a Stripe-árak **nem változnak** ezzel a döntéssel.
- **Eltérés a mai kódtól (követő munka, a nyilvános indulás előtt):** a `PlanSeeder` ma Kezdő (5 990 Ft), Üzlet (12 990 Ft), Prémium (24 990 Ft) és Barát csomagot ismer (a régi, nem publikus Start sor 3 990 Ft-on marad, TD46), más limitekkel (pl. Üzlet: 10 felhasználó, 20 000 tétel, 3 telephely), a Marketplace és az AI kiegészítő 1 000 Ft; a döntésben nincs Start csomag; a limitkulcsok közül hiányzik a csomagonkénti webshop-csatorna és havi rendelésszám (ma csak a Marketplace kiegészítőn van), az AI-keret ma költségkeret (cent), nem kérésszám; a 14 napos próba 30 napra változik; az extra felhasználó, telephely, csatorna és az AI-csomag kiegészítőként új. Ezek a Core (csomagok, limitkulcsok), a Billing (árjegyzék) és a Channels/AI szálak közös, Architekt által egyeztetett munkája.
- **Hatás:** az árgarancia (D22) az itt rögzített árra vonatkozik, amikor az árak élesednek; a nyilvános ártábla és a jogi szövegek (ÁFA-kulcs, ÁSZF) jóváhagyása a D5 hatókörében marad.

> A Billing modul tervdokumentumának (`../billing-module-design.md`) saját, modulon belüli D-sorszámozása van (D1–D21); az itteni D20–D29 a pilot Owner-döntései, a két sorszám nem azonos.

## Nyitott pontok (a Tulajdonosnál)

A kérdéseket az ügynök nem találja ki; a válasz a Tulajdonosé.

| Pont | Mi kell | Mit blokkol |
|---|---|---|
| D5 jogi átvilágítás | döntés a terjedelemről és az időpontról (A/B/C), a `config/legal.php` helyőrzőinek kitöltése | az első külső bérlő meghívását (a D10 szerint a pilot bérlők külső felek) |
| Hostman pontos adatközpontja | az ország Németország (a Tulajdonos a németországi szervert használja, `hosting.location`); a **város/adatközpont** a Hostman nyilvános jogi oldalain nincs megadva: a Tulajdonos a vezérlőpulton vagy a Hostmantól tudja meg | a pontosabb leírást a jogi szövegekben (nem blokkoló) |
| Hostman DPA | a Hostman nyilvános oldalain a **mi ügyfél-tartalmunkra (bérlői személyes adatok) vonatkozó adatfeldolgozási megállapodás nem található**: be kell kérni (info@hostman.com, dpo@hostman.com) vagy ellenőrizni a vezérlőpulton; a jogi átvilágítás (D5) része. A Hostman Privacy Policy szerinti SCC/adattovábbítás a Hostman saját harmadik feles szolgáltatóira (Stripe, Google stb.) vonatkozik, **nem a mi tárolásunkra**; ennél többet nem állítunk | az első külső bérlő meghívását (adatfeldolgozói lánc, GDPR 28. cikk), a D5 átvilágítást |
| Jogi helyőrzők (`config/legal.php`) | a szolgáltató cégadatai (`provider.legal_name`, `.address`, `.tax_number`, `.registration`, `.phone`), az `email.provider` (D3: SMTP-szolgáltató vagy Resend, nincs eldöntve) és az `invoicing.provider` (a szolgáltató saját számlázása, D16): a Tulajdonos adja, nem kitalálható; a `legal.reviewed` `false` marad | a `legal-placeholders` ellenőrzést, a nyilvános jogi szövegeket, az első külső meghívót |
| Billingo-élesítés ütemezése (D16) | a K-1, a kapcsoló és a sztornó/módosító számla a pilot első hetei elé kerül a fejlesztési sorba: a konkrét sorrend a fejlesztési tervben | a számlakiállítást a platformon |
| Második kulcsőrző | ki a vészhelyzeti második kulcsőrző, és hol van a nyomtatott vagy hordozható másolat (D2) | az `APP_KEY` és a mentési kulcsok védelmét, az első telepítést |
| S3 kulcsok | a Hostman S3 (alkalmazás) és a Hetzner Object Storage (mentés) hozzáférési kulcsai, külön kulcspár, csak a saját vödörre | az első telepítést és a mentés próbáját |
| Domain/DNS hozzáférés | a `vendolum.com` és a Cloudflare DNS kezelésének átadása vagy a rekordok beállítása a Tulajdonos által; a pilot gazdaneve | a TLS-t, az e-mail hitelesítést (SPF, DKIM, DMARC), az első telepítést |
| Resend kulcs és feladó-domain | a Resend API-kulcs (a Tulajdonos adja telepítéskor, nem kerül a tárba), a feladó-domain ellenőrzése | a regisztrációt, a belépést, a meghívót, a jelszó-visszaállítást |
| Könyvelői válaszok | (1) a módosító okirat napja, (2) az ÁFA-kerekítés, (3) a kerekítési különbözet ([`../modules/ReceiptData/production-checklist.md`](../modules/ReceiptData/production-checklist.md)) | az éles NAV-beküldést |
| AJT/KAH jelölés | az Axel `AJT`/`KAH` megfeleltetése (D6, D10) | az Import profilját |
| `main` védelem: `strict: true` | a „branch up to date" követelmény (`strict: true`) lazítása, vagy merge queue bevezetése | a PR-ok beolvadásának menetét (jelenleg minden beolvadás előtt frissíteni kell az ágat) |
| Az első éles kiadás időzítése | mikor készül az `rc`, illetve a `v2.0.0`: **csak a Tulajdonos jelére**; a go-live ellenőrzőlista a `main`-ben van, benne a VPS-es CI-futtató `vendolum-docker-1` eltávolításával (kiadás-napi lépés) | az élesítést |
| D7 támogatási cím és válaszidő | a postafiók címe és a vállalt válaszidő | a pilot visszajelzési csatornáját |
| D9 Stripe-kulcsok | a Stripe API-kulcsok (teszt és éles) | az éles fizetést |
| D20 ÁSZF módosítási záradék | a díjváltoztatásra vonatkozó záradék jogi szövege és jóváhagyása (a D5 hatókörében) | az első áremelést |
| D22 garancia-szöveg | az „Az első élő fizetésed napjától 12 hónapig…” vállalás jogi jóváhagyása; a pilot indulásakor az `early_customer_guarantee_until` beállítása (a pilot indulása + 6 hónap) | a `billing.price-guarantee` flag bekapcsolását |
| D23 ajánlói szabályzat és adózás | a nyilvános játékszabály szövege és a számlakredit adózási kezelése (a könyvelő, D6) | a `billing.referrals` flag bekapcsolását |
| D29 AI-keret és -ár (TD20) | a modellszolgáltató és a költség (a kérésszám-keret és az AI-csomag ára ehhez igazítandó) | az AI-csomag és a nyilvános ártábla véglegesítését |
| D29 belépő csomag (TD44, TD45, TD47, TD51) | a pilot ár-ellenőrzés és a csatorna-támogatási mérés; a saját számlázó élesítése (TD45: OI0b–OI20, kb. 48–62 nap; a jogi/könyvelői megerősítések TD9, TD13–TD16, TD19, TD21, TD29–TD31; Object Lockos vödör a D28-hoz); a több pénznemű árak és az ÁFA külföldön | a belépő csomag és a több pénznemű ártábla nyilvános indulása |

## Kockázatok

- **Éles NAV-beküldés a könyvelői válaszok előtt.** A D15 szerint a számlázás is éles módú lehet (a D16 szerint a pilot ezt a Billingo-élesítésig nem használja), de a módosító okirat napja, az ÁFA-kerekítés és a kerekítési különbözet (D6) kérdései nincsenek megválaszolva. Amíg ezek nincsenek meg, az éles NAV-beküldés téves bizonylatokat és adóhatósági következményeket kockáztat; a beküldés bekapcsolása külön tulajdonosi lépés, és a flag alapból KI marad.
- **A pilot bérlők külső felek.** A D10 szerint barátok, de jogilag külső személyek, akiknek az adata a pilot után is megmarad. Az **első meghívó előtt** kell a jogi átvilágítás (D5) és a `legal.reviewed` átbillentése (ez fájlérték, kiadással jár, és az elfogadási verziók léptetésével): addig a nyilvános szövegek „tervezet" sávval jelennek meg. A belső pilot tudomásul vétellel indulhat (D5 B lehetőség), de ez a Tulajdonos külön döntése.
- **Éles Stripe a Tulajdonos kulcsai nélkül nem lehetséges.** A D9 szerint a szolgáltató a Stripe, de a kulcsokat a Tulajdonos még nem adta meg: addig `BILLING_MODE=test`, a `billing.checkout` KI.
- **Az adat a pilot után is megmarad (D10), és a valódi visszaállítási próba (K-5) csak a pilot után készül (D17).** A pilot adatai a Hetzner Object Storage-ra mentve vannak (az időzített mentés ettől még fut), de a `ft-backup drill` és a B1–B11 próba **valódi éles gépen és valódi külső tárolón még nem futott**: addig nem tudjuk, hogy a mentés ténylegesen visszaállítható-e. Ez a **próbálatlan visszaállítás kockázata**, amelyet a Tulajdonos vállalt; az első pilot-hetek végéig kötelező lefuttatni. Hetzner és Hostman S3-on semmi nincs kipróbálva.
- **A jogi szövegek még helyőrzőket tartalmaznak.** A `hosting.provider` (Hostman LTD, D11), a `hosting.location` (`Németország`) és a `payment.provider` (`Stripe`, D9) ki van töltve, de a szolgáltató cégadatai (`provider.legal_name`, `.address`, `.tax_number`, `.registration`, `.phone`), az `email.provider` és az `invoicing.provider` nem: a nyilvános szöveg és az adatfeldolgozók listája addig hiányos (és a Hostman DPA-ja hiányzik); az `ft:preflight` a `legal-placeholders` ellenőrzéssel jelzi.
