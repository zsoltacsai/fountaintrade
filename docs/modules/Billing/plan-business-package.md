# Belépő csomag (Kezdő / Starter) – D29 kiegészítés

Állapot: **a Tulajdonos döntött (2026-12-13)**, lásd a 7. pontot. Dokumentum-only: a kód, a `PlanSeeder`, az árjegyzék, a Stripe-árak és a flagek **nem változnak**; a belépő csomag és a több pénznemű árak nincsenek élesben.
Kapcsolódó döntések: [`../../operations/owner-decisions.md`](../../operations/owner-decisions.md) D29, [`../Invoicing/own-invoicer/owner-decisions.md`](../Invoicing/own-invoicer/owner-decisions.md) TD24 (csomagbesorolás), TD25 (keret kimerülése), [`../Channels/owner-decisions.md`](../Channels/owner-decisions.md) TD5, TD20.
Az árak havi **nettó** összegek, +27% ÁFA (HUF). A bruttó csak tájékoztató.

Feltevések (a számokban jelölve):
- Árfolyam a 7. pont árlistájához: **1 € = 370 Ft** (a D29 táblájából: 12 990 Ft ≈ 35 €), **1 £ = 430 Ft**, **1 $ = 340 Ft** (utóbbi kettő **feltevés**, az árlista dátumán frissítendő).
- Támogatási költség: 100 Ft/perc (6 000 Ft/h belső óradíj, **feltevés**).
- Csatorna-infra: 100 Ft/hó; megosztott infra: 300 Ft/hó (**feltevés**, nem mért).

## 0. Összefoglaló

- **Csomag:** Kezdő / Starter (`starter`), **5 990 Ft/hó nettó** (7 607 Ft bruttó), **1 felhasználó (fix)**, 1 kassza, 1 telephely, **1 WooCommerce-csatorna**, **100 rendelés/hó (lágy)**, **nincs AI**, számlázás benne.
- **Számlázás minden csomagban:** Kezdő 50 számla + 50 levél/hó, Üzlet 100 + 100, Prémium 500 + 500. Túllépéskor figyelmeztet és enged (TD25), 3× keret fölött új számla blokkolt, sztornó és módosító mindig kiállítható.
- **Számlázási háttér (TD45, döntve):** indulásnál a **saját számlázó** (`invoicing-own` + országmodul). A külső Billingo / Számlázz.hu adapter opcionális marad. **Kockázat:** az éles indulás a saját számlázó szeleteitől (OI0b–OI20, kb. 48–62 nap) és a jogi/könyvelői megerősítésektől függ; ha a saját számlázó nem készül el az indulásra, a döntést újra kell nyitni (8. pont).
- **Csatorna-fedezet:** a 35%-os teljes terhelésű fedezet határa **~32 perc/hó** támogatás. Csatornával 30 perc mellett ~39%; a TD48 védelmek nélkül ez nem tartható.
- **Kannibalizáció:** a 100 rendelés és az 1 fő fix határt húz az Üzlet (1 000 rendelés, 3 fő) elé. A kockázat a kis webshopoknál marad; az Üzletet a 7 000 Ft/hó különbség és a beszerzés védi.
- **Árak több pénznemben (TD47, előzetes):** EUR, GBP, USD, HUF mellett; fix árlista, pszichológiai kerekítés, nem élő (7. pont).

## 1. A csomag limitjei és tartalma

| Limit / tartalom | **Kezdő / Starter** | Üzlet / Business (D29) | Prémium / Premium (D29) | Megjegyzés |
|---|---|---|---|---|
| Havi ár, nettó (bruttó) | **5 990 Ft** (7 607 Ft) | 12 990 Ft (16 497 Ft) | 24 990 Ft (31 737 Ft) | D29 |
| Éves (10 hó), nettó | 59 900 Ft (76 073 Ft bruttó) | 129 900 Ft | 249 900 Ft | 2 hó ingyen |
| Felhasználó (`users`) | **1 (fix, TD49)** | 3 | 10 | nincs kiegészítő |
| Kassza (`registers`) | **1** | 3 (PlanSeeder) | 15 (PlanSeeder) | a PlanSeeder-értékek alapján |
| Telephely (`locations`) | **1** (kiegészítővel bővíthető) | 1 | 3 | |
| Tétel / termék (`products`, a szinkronozottakat is) | **500** | 1 500 | korlátlan | kemény (TD48) |
| Rendelés/hó (`orders_per_month`, új kulcs) | **100** | 1 000 | 5 000 | lágy limit; „rendelés” = értékesítési bizonylat (POS + webshop + kézi) |
| WooCommerce-csatorna (`webshop_channels`, új) | **1** (kemény, nincs extra) | 1 (+ extra csatorna kiegészítő) | 3 | TD37, TD48 |
| Szinkron-ablak (`channels.sync-interval`, új feature-érték) | **15 perc** | 5 perc | 5 perc | TD48 |
| AI-kérés/hó (`ai_requests_per_month`, új) | **0 (nincs AI)** | 100 | 500 | TD50; AI-csomag nem vásárolható Kezdőn |
| Kiállítható számla/hó (`own_invoices_per_month`, új) | **50** | 100 | 500 | TD39 |
| Kiküldött számla-levél/hó (`invoice_emails_per_month`, új) | **50** | 100 | 500 | TD39 |
| Tárhely (`storage_mb`) | **2 048** | 5 120 | 20 480 | |

### 1.1 Mit tartalmaz a Kezdő

- Kassza: POS offline, nyugta, visszáru, napi zárás.
- Katalógus: címkenyomtatás, import; készlet (egy telephelyen).
- Értékesítés, vevők.
- **1 WooCommerce-csatorna:** termék- és készletszinkron, beérkező webshop-rendelések jóváhagyással, 15 perces szinkron-ablakkal (lásd 3.).
- **Számlázás:** a saját számlázó keretes szelete (TD45).
- Alap riportok és CSV-export.

### 1.2 Mit NEM tartalmaz (és miért)

| Nincs a Kezdőben | Ok |
|---|---|
| AI (asszisztens, 0 kérés) és AI-csomag | TD50: a 2%-os AI-költség helyett a belépő ár tisztább; AI-csomag Kezdőn nem vásárolható. |
| Több felhasználó (kiegészítő is) | TD49: a Kezdő 1 felhasználó fix; a 3 fő az Üzlet. |
| Beszerzés (`purchasing.*`) | Üzlet-érték (D29, TD42). |
| Gyártás (BOM, megrendelés) | Prémium; az Üzlet-hez vásárolható (6 990 Ft). Kezdőn nem vásárolható. |
| Második és további csatorna, marketplace, feed | Üzlet-tól (extra csatorna 2 990 Ft); a marketplace a Marketplace kiegészítő (TD5). |
| Gyorsabb (5 perces) szinkron | Üzlet-tól. |
| Többpénznemű készlet, árfolyam-kezelés | Üzlet-tól. (A csomag ára több pénznemben érhető el, 7. pont.) |
| Hűség, kuponok, kedvezmények | Üzlet-tól. |
| Kassza-munkamenetek, bankszámla-összevetés | Üzlet-tól. |
| Haladó riport (előrejelzés, árrés) | Üzlet-tól. |
| NAV bejövő számla-szinkron | Üzlet-tól. |
| API, egyedi szerepkörök, prioritásos támogatás | Prémium. |
| Felhőbe mentés | Üzlet-tól. |

**Lágy vs. kemény limit:** felhasználó, tétel, telephely, kassza, csatorna és tárhely **kemény** (új létrehozása blokkolt, a meglévő adat marad). A rendelés/hó **lágy**: az eladást és a beérkező webshop-rendelést nem blokkoljuk; 80%-nál és 100%-nál figyelmeztetés, Üzlet-javaslat. Az AI-kérés (Üzlet, Prémium) kemény.

## 2. Számlázás minden csomagban

### 2.1 Keretek és viselkedés (TD39, TD40, TD43 – döntve)

| Csomag | Számla/hó | Számla-levél/hó | Túllépés |
|---|---|---|---|
| Kezdő / Starter | 50 | 50 | figyelmeztet (80%, 100%), enged; 3× keret (150 számla) fölött új számla blokkolt |
| Üzlet / Business | 100 | 100 | ugyanaz |
| Prémium / Premium | 500 | 500 | ugyanaz |

- **Számláló:** naptári hónaponként nullázódik.
- **Sztornó és módosító** számla mindig kiállítható, nem számlálódik.
- **Csak a számla-levél** számlálódik a kerethez; a PDF-letöltés és a bérlői hivatkozás nem (TD26: az első kiadásban csatolmány).
- **Platform-tranzakciós e-mailek** (jelszó, POS-nyugta-e-mail) nem számlálódnak a számla-levél keretbe; fair-use plafon Kezdőn: 500/hó.
- **Upgrade mid-hónapban:** a keret azonnal nő, a számláló folytatódik.
- **Túllépési díj:** nincs az első évben (TD40).

### 2.2 Keret kimerülésekor (TD25, TD40 – döntve)

1. 80%: banner a felületen, e-mail a tulajdonosnak.
2. 100%: a számlázás **továbbmegy**, a túllépés naplózott, a bérlő figyelmeztetést lát.
3. 3× keret fölött: új számla-kibocsátás blokkolt; sztornó és módosító továbbra is megy; upgrade vagy a következő hónap.

### 2.3 Költségbecslés számlánként (feltevések)

| Tétel | Egység | Becslés | Feltevés / forrás |
|---|---|---|---|
| PDF-tárolás 13 év (D28) | 1 számla, 150 KB, 3 példány, objektumtár-referencia (~0,023 $/GB-hó) | ~0,5–1 Ft az élettartamra | a szolgáltató: Hetzner Object Storage (próbált, [`app-storage-runbook.md`](../../operations/app-storage-runbook.md)); díjtétel **nem igazolt**, ellenőrizendő |
| PDF-renderelés (CPU) | ~200 ms worker-idő | ~0,02–0,05 Ft | feltevés, nem mért |
| NAV-hívás (Online Számla) | ~2–3 hívás / számla | ~0 Ft díj | feltevés: nincs hívásdíj; **ellenőrizendő** |
| E-mail (Resend) | 1 levél | ~0,15–0,3 Ft | Pro ~20 $/50 000 levél (≈0,14 Ft), túllépés 0,90 $/1 000 (≈0,31 Ft); a források ellentmondanak, a Resend árlapja a mérvadó |
| Számlázás változó költsége (keret kihasználva) | Kezdő 50+50 | **~65 Ft/hó** | Üzlet 100+100 ≈ 130 Ft; Prémium 500+500 ≈ 650 Ft |

**Megőrzés (D28, 13 év):** az Object Lock a próbavödrön **nincs bekapcsolva**; a platformszámlák zárt tárolásához új, Object Lockos vödör kell, mert utólag nem biztos, hogy bekapcsolható. Ez az indulás előfeltétele (9. pont).

## 3. WooCommerce-csatorna a Kezdőben (TD48 – döntve, a védelmekkel)

### 3.1 Terhelés

- **Szinkron-forgalom:** 100 rendelés/hó → ~200 beérkező webhook; a készletkiküldés összevonva (15 perces ablak) ~100–300 push/hó. Ez ~300–500 feladat/hó; a számítási és adatbázis-költség ~100 Ft/hó (**feltevés**).
- **A bolt szerverén** a terhelés a bérlőé; a kliens tartsa a WooCommerce API korlátait (visszalépés, újrapróbálkozás).
- **Támogatás:** a legnagyobb tétel. Feltevés: a párosítás egyszeri ~90 perc (első évben ~8 perc/hó átlagban), tartós csatorna-támogatás célja ~10 perc/hó.

### 3.2 Védelmek (TD48, döntve)

1. **1 csatorna kemény korlát** (`webshop_channels` = 1); extra csatorna nem vásárolható Kezdőn.
2. **Szinkron-ablak 15 perc** (Üzlet 5 perc): a készlet-kiküldés összevont, eseményenként nem megy ki.
3. **Tétel-kemény korlát 500** a szinkronozott termékekre is.
4. **Rendelés 100/hó lágy:** a beérkező webshop-rendelést nem dobjuk el; a túllépésnél a bérlő értesítést és Üzlet-javaslatot kap, a sorrend megmarad.
5. **Támogatási hatókör:** a párosítás egyszeri segítség (1 alkalom); a WooCommerce-oldali hibák (bővítmény, tárhely, téma) kívül esnek; a mi oldalunk: a szinkron-napló, a webhook- és API-hibák.
6. **Önkiszolgáló párosítás** (kézi REST-kulcs és útmutató; a varázsló később).
7. **Nincs marketplace és feed** Kezdőn.
8. **Mérés:** a támogatási percet külön kell rögzíteni az alapra és a csatornára (TD44), hogy a 30 perc/bérlő/hó keret ellenőrizhető legyen.

### 3.3 Támogatási keret és fedezet

Keret: alap 20 perc/hó + csatorna ≤10 perc/hó = **legfeljebb 30 perc/hó** Kezdő-bérlőnként. A 35%-os fedezeti határhoz legfeljebb **~32 perc** fér bele (8. pont).

## 4. Kiegészítők és eligibilitás (TD41, TD49 – döntve)

| Kiegészítő (nettó/hó) | Kezdő | Üzlet | Prémium | Megjegyzés |
|---|---|---|---|---|
| Gyártás (6 990) | nem | igen | (benne) | |
| Extra csatorna (2 990) | nem | igen | igen | Kezdő: kemény 1 csatorna |
| Extra felhasználó (2 490) | **nem** (TD49) | igen | igen | |
| Extra telephely (2 990) | igen | igen | igen | Kezdőn ez az egyetlen kiegészítő |
| AI-csomag (+1 000 kérés, 4 990) | **nem** (TD50) | igen | igen | |

**Üzlet-ajánlás (TD49, döntve):** ha a csomag + kiegészítők együtt eléri az Üzlet árának **80%-át** (10 392 Ft), a felület Üzletet ajánl. Kezdőn ez 2 extra telephelynél következik be (5 990 + 2 × 2 990 = 11 970 Ft); 1 extra telephely (8 980 Ft) alatt nem.

## 5. Kannibalizáció az Üzlethez képest

| Szempont | Kezdő | Üzlet | Különbség |
|---|---|---|---|
| Felhasználó | 1 fix | 3 | 3× |
| Tétel | 500 | 1 500 | 3× |
| Rendelés/hó | **100** | 1 000 | 10× |
| WooCommerce-csatorna | 1 (extra nincs) | 1 + extra (2 990 Ft) | |
| Szinkron-ablak | 15 perc | 5 perc | |
| AI-kérés/hó | 0 | 100 | |
| Beszerzés | nincs | van | |
| Gyártás kiegészítő | nincs | 6 990 Ft | |
| Hűség, kedvezmény, kassza-munkamenet, többpénznem, haladó riport, NAV-bejövő, felhőmentés | nincs | van | |

**Kockázat: közepes.** Egyfelhasználós, 100 rendelés alatti webshopos bolt most Kezdőt választhat Üzlet helyett, 7 000 Ft/hó nettó bevétel-különbséggel. A 10× rendelés-különbség és a 3× felhasználó-különbség a fő védelem; a beszerzés és a gyorsabb szinkron az Üzlet második érve.

Az Üzlet leírása (HU „Több telephely, webshop” → „Több felhasználó, beszerzés, nagyobb forgalom”) átírandó, mert a webshop már nem egyedi Üzlet-érv.

## 6. Az AI Kezdőben (TD50 – döntve)

- A Kezdőn **0 AI-kérés**; az AI-csomag nem vásárolható Kezdőn. Az AI-funkció nincs a Kezdő modulkészletben.
- Az AI-költség (2,7–8,2 Ft/kérés, feltevés) így nem terheli a Kezdőt; a fedezetszámok ezt már nem tartalmazzák.

## 7. Több pénznemű árak (TD47, javaslat, előzetes, nem élő)

**Elv:** HUF az alapár; a többi pénznem **fix árlista**, nem napi árfolyam (a `fountaintrade-plan.md` szerint), pszichológiai végződéssel (.90 / .99), az átváltási különbség ±5%-on belül. Az árlista pénznemenként külön sor (v2), a Stripe pénznemenként külön ár-objektum. A pénznem a bérlő országából (`currencyFor`), nem a böngészőből.

**Havi nettó, előzetes:**

| Csomag | HUF | EUR | GBP | USD |
|---|---|---|---|---|
| Kezdő | 5 990 | **16,90** (HUF-ekv. 6 253, +4%) | **13,90** (5 977, −0%) | **17,90** (6 086, +2%) |
| Üzlet | 12 990 | **34,90** (12 913, −1%) | **29,90** (12 857, −1%) | **37,90** (12 886, −1%) |
| Prémium | 24 990 | **67,90** (25 123, +1%) | **57,90** (24 897, −0%) | **72,90** (24 786, −1%) |

**Éves (10 hó), előzetes:** Kezdő €169 / £139 / $179; Üzlet €349 / £299 / $379; Prémium €679 / £579 / $729.

**Kiegészítők, havi nettó, előzetes:**

| Kiegészítő | HUF | EUR | GBP | USD |
|---|---|---|---|---|
| Gyártás (Üzlet) | 6 990 | 18,90 | 16,25 | 20,90 |
| Extra csatorna (Üzlet, Prémium) | 2 990 | 8,10 | 6,95 | 8,90 |
| Extra felhasználó (Üzlet, Prémium) | 2 490 | 6,90 | 5,90 | 7,40 |
| Extra telephely | 2 990 | 8,10 | 6,95 | 8,90 |
| AI-csomag (Üzlet, Prémium) | 4 990 | 13,90 | 11,90 | 14,90 |

**Megjegyzések:**
- Az értékek **előzetesek, nem élők**; a véglegesítés az árlista dátumán, aktuális árfolyammal történik.
- Stripe: pénznemenkénti minimális díjösszeg és kerekítés ellenőrizendő.
- **Számlázás külföldi pénznemben:** az első kiadásban a saját számlázó HUF-only (TD18: az OI16 külföldi pénznem későbbi). A külföldi bérlő számlája az általános profilban helyi PDF lehet; a pénznem-kezelés ezért a számlázási szeletekhez is függ.
- **ÁFA:** az EU-s B2C határon átnyúló szolgáltatásnál az OSS-kezelés, az UK-ban a brit ÁFA, az USA-ban az államonkénti forgalmi adó külön nyitott pont (**TD51**); a kiírt ár nettó vagy bruttó legyen-e, szintén nyitott.

## 8. Upgrade-út

- **Kezdő → Üzlet vagy Prémium:** azonnal, arányosítva (a különbség a hátralévő napokra díjazódik). Minden adat megmarad; az új funkciók és limitek azonnal élnek.
- **Üzlet → Kezdő (lefelé):** a periódus végén. Ha a használat meghaladja a Kezdő limitet (több mint 1 felhasználó, 500 fölötti tétel, 100 rendelés fölötti havi átlag, több csatorna, AI-használat), a váltás addig blokkolt, amíg a bérlő csökkent.
- **Lefelé nincs adattörlés:** a nem elérhető funkciók adata csak olvasható marad és exportálható; a számlák PDF-je mindig letölthető (D28).

## 9. Döntések (2026-12-13, Tulajdonos) és nyitott pontok

| # | Döntés | Állapot |
|---|---|---|
| TD36 | Név: **Kezdő / Starter** (`starter`). HU/EN: Kezdő/Starter (belépő), Üzlet/Business (kulcs `business`, változatlan), Prémium/Premium (`premium`), Barát/Friend (`friend`, belső). A régi `start` sor nem publikus (TD46). | **döntve** |
| TD37 | Csatorna Kezdőn: **1** WooCommerce-csatorna. | **döntve** |
| TD38 | Rendelés 100/hó, **lágy** limit (az eredeti 300 javaslatot a Tulajdonos 100-ra írta át). „Rendelés” = értékesítési bizonylat (POS + webshop + kézi). | **döntve** (100) |
| TD39 | Számlakeret: Kezdő 50+50, Üzlet 100+100, Prémium 500+500 (számla + levél/hó). | **döntve** |
| TD40 | Túllépés: figyelmeztet és enged (TD25), 3× plafon fölött blokk (sztornó/módosító kivétel), nincs túllépési díj az első évben. | **döntve** |
| TD41 | Kiegészítő-eligibilitás (4. pont). | **döntve** |
| TD42 | Beszerzés Kezdőn: nincs. | **döntve** |
| TD43 | Próba 30 nap Üzlet-szintű funkciókkal; a számlázás a próbában csak előnézet (TD6, D16); platform-levelek fair-use plafonja Kezdőn 500/hó, nem számlálódnak a számla-levél keretbe. | **döntve** |
| TD44 | Ár: **5 990 Ft indulásnak**; ár-ellenőrzés az első 10–20 pilot ügyfélnél; külön mérni a támogatási percet az alapra és a csatornára. Tartós 30 perc/hó fölött a 6 990 Ft-os korrekció jár. | **döntve** |
| TD45 | **Számlázási háttér indulásnál: a saját számlázó** (`invoicing-own` + országmodul). A külső Billingo / Számlázz.hu adapter opcionális marad. Függőségek és kockázat: lásd 10. pont. Ha a saját számlázó nem lesz kész az indulásra, a döntés újranyitandó. | **döntve** (kockázattal) |
| TD46 | A régi `start` sor (3 990 Ft, PlanSeeder) archiválva, nem publikus; a `starter` új kulcs. | **döntve** |
| TD47 | Több pénznemű árak (EUR, GBP, USD, HUF mellett): előzetes értékek a 7. pontban, fix árlista, pszichológiai kerekítés, **előzetes, nem élő**. | **javaslat, előzetes** (a Tulajdonos véglegesíti) |
| TD48 | Csatorna-védelmek (3.2). | **döntve** |
| TD49 | Kezdő: 1 felhasználó fix, nincs extra felhasználó; 80%-os Üzlet-ajánlás. | **döntve** |
| TD50 | Kezdő: 0 AI-kérés; AI-csomag nem vásárolható Kezdőn. | **döntve** |
| TD51 | ÁFA külföldi piacra: OSS (EU B2C), brit ÁFA, USA-államonkénti adó; a kiírt ár nettó vagy bruttó. | **nyitott** |

## 10. A saját számlázó indulásának függőségei és kockázata (TD45)

Az indulás a saját számlázótól függ, mert a „számlázás minden csomagban” ígéretet a saját számlázó adja; a Billingo / Számlázz.hu adapter nem a mérvadó háttér.

- **Szeletek:** OI0b–OI20, becslés **kb. 48–62 nap** (a koordinátor adata).
- **Jogi és könyvelői megerősítések:** TD9, TD13–TD16, TD19, TD21, TD29–TD31, valamint D5 (jogi átnézés), D6 (könyvelő), D17 (visszaállítási próba).
- **NAV-előfeltételek:** TD10 (tesztkörnyezeti regisztráció, a kulcsok titokkezelő úton), TD12 (softwareId, postafiók), a TD31 szerinti írásos bérlőnkénti jóváhagyás az éles NAV-hoz.
- **PDF-könyvtár:** TD5 (OI3 mérés; a licenc jogi kérdés).
- **Megőrzés:** D28 (13 év, platformszámlák): **Object Lockos vödör** kell; a jelenlegi próbavödörön az Object Lock nincs bekapcsolva (`app-storage-runbook.md`, 2026-12-13 mérés).
- **Külföldi pénznem:** TD18 / OI16 később; a HUF-only indulás miatt a külföldi bérlő számlázása korlátozott (7. pont).
- **Próba:** a számlázás a próbában csak előnézet (TD6, D16).

**Kockázat:** ha bármelyik előfeltétel (különösen a jogi/könyvelői megerősítés, a NAV-tesztkörnyezet vagy az Object Lock vödör) nem áll az indulásra, a TD45 döntést újra kell nyitni; a lehetséges megoldás a külső adapter ideiglenes használata Kezdőn és Üzleten, ami a TD45-tel ellentétes, és Tulajdonosi döntést kér.

## 11. Hatás a kódra és a dokumentumokra (javaslat, nincs végrehajtva)

| Terület | Változás | Gazda |
|---|---|---|
| Core: `PlanSlug` | új `starter` eset | Architekt (Contracts) |
| Core: `PlanSeeder` | új csomag (`starter`), HU/EN címkék, `start` archiválása; a pénznemenkénti árak (HUF, EUR, GBP, USD) a meglévő `minorPrices` formában | Core + Architekt |
| Core: limitkulcsok | `webshop_channels` (Kezdő 1), `orders_per_month` (Kezdő 100), `ai_requests_per_month` (Kezdő 0), `own_invoices_per_month`, `invoice_emails_per_month`; az AI-keret cent-alapúról kérésszámra áll át | Core |
| Core: feature-érték | `channels.sync-interval` (15 / 5 perc) | Core + Channels |
| Core: kiegészítő-jogosultság | `eligible_plans` (Kezdő: csak extra telephely) | Core |
| Billing: árjegyzék | Kezdő, Üzlet, Prémium HUF/EUR/GBP/USD (7. pont, fix sorok); éves = 10× | Billing |
| Billing: Stripe | pénznemenkénti ár-objektumok; minimális díjak ellenőrzése | Billing |
| Billing: próba | 14 → 30 nap, Üzlet-szintű funkciókkal | Billing |
| Billing: `details.md` | csomagtábla frissítése (Kezdő oszlop, AI 0, rendelés 100, pénznemek) | Billing |
| Invoicing (OI0b) | `own_invoices_per_month`, `invoice_emails_per_month`; naptári hónapos számláló; túllépés-viselkedés; sztornó/módosító kivétel | Invoicing |
| Invoicing: háttér | a saját számlázó az indulási háttér (TD45); a `single-provider` adapter opcionális | Invoicing |
| Channels (C3) | csatorna-kapu `webshop_channels` alapján; szinkron-ütemező `sync-interval`; támogatási percek mérése | Channels |
| AI-kvóta | `ai_requests_per_month` számláló, kemény stop; Kezdőn nincs | AI/Channels |
| Frontend | belépő csomag szövege (HU/EN), árképernyő pénznemenként, Üzlet-ajánlás (80%), Üzlet-leírás | Frontend |

## 12. Versenytársak belépő csomagjai (nyilvános, **nem ellenőrzött**)

A Haiku-féle versenytárs-jelentés **nincs a tárban** (a koordinátortól kell). Az alábbi számok 2026-os nyilvános keresésekből származnak, ellentmondásosak, harmadik fél oldalairól jönnek.

| Szereplő | Mit találtunk | Megbízhatóság |
|---|---|---|
| Shoprenter (webshop-platform) | Bronze 5 990 Ft/hó nettó (éves 4 992); Silver 19 990 vagy 17 490 (két forrás) | közepes |
| Billingo (számlázó) | egy összesítő: Free (50 számla/év), Auto 4 990 Ft/év, Premium 19 990, Profi 39 990; másik: Basic 20 280 Ft/év nettó | alacsony |
| Számlázz.hu (számlázó) | négy csomag; a havi díj nem található megbízható forrásban; Számla Agent 1 990 vagy 2 690 Ft + ÁFA/hó (ellentmondó) | alacsony |
| SumUp Fizetés–Plus | 8 299 Ft/hó (fizetésfeldolgozás, nem kassza) | nem összehasonlítható |
| Resend (e-mail, szállító) | Pro ~20 $/50 000 levél; túllépés 0,90 $/1 000 | ellentmondó; az árlap a mérvadó |

## 13. Fedezet (számok, feltevésekkel)

Kezdő 50+50 számla, 0 AI, 100 rendelés, 1 csatorna, 5 990 Ft nettó:

| Tétel | Ft/hó | Feltevés |
|---|---|---|
| Bevétel nettó | 5 990 | D29 |
| Kártyadíj (Stripe, a bruttó 7 607 Ft után: 1,5% + 0,25 €) | 207 | publikus EU-díj, **ellenőrizendő**; a Billing B7 adaptere a mérvadó |
| Megosztott infra-részesedés | 300 | **feltevés, nem mért** |
| Számlázás változó (50+50) | 65 | 2.3 |
| Csatorna-infra (sync-sor, webhook, napló) | 100 | **feltevés** |
| AI | 0 | TD50 |
| **Cash-szintű hozzájárulás** | **~5 318 (≈89%)** | |
| Támogatás, csatorna nélkül (20 perc × 100 Ft) | −2 000 | feltevés |
| **Teljes terhelésű, csatornával, 30 perc** (20 alap + 10 csatorna) | **~2 318 (≈39%)** | |
| Teljes terhelésű, 35 perc (20 + 15, védelmek nélküli eset) | ~1 818 (≈30%) | |

**Határ:** a 35%-os teljes terhelésű fedezethez legfeljebb **~32 perc/hó** támogatás fér bele (5 318 − 2 097 = 3 221 Ft, 100 Ft/perc). **Érzékenység:** 8 000 Ft/óra belső díj (133 Ft/perc) esetén a határ ~24 perc, és a 30 perces keret ~22%-ra esik. Ezért a mért támogatási percek (TD44) a döntő adat.

**Ha 6 990 Ft:** a változó költség ~690 Ft (Stripe 225 Ft-tal), a 35%-os határhoz ~38 perc/hó támogatás fér bele; az áremelés ~6 perc többletet ad, ezért a védelmek a fő eszköz.

A fix költségek (NAV-megfelelés, jogi, licenc, ügyfélszolgálat) bérlőszám-függő fedezete a képlettel: fix havi költség ÷ bérlőnkénti hozzájárulás.

## 14. Nincs kipróbálva

- A költség- és hozzájárulás-számok, a pénznem-árfolyamok és az infra-költség feltevések; nem mértem, nem ellenőriztem.
- A támogatási perceket a pilot még nem mérte.
- A Haiku-versenytárs-jelentés nem volt elérhető a tárban.
- Nincs kód-, teszt- vagy CI-futás: docs-only.

## Hivatkozások

- [`../../operations/owner-decisions.md`](../../operations/owner-decisions.md) (D28, D29, D31)
- [`../../operations/app-storage-runbook.md`](../../operations/app-storage-runbook.md) (Hetzner próba, Object Lock)
- [`details.md`](details.md) „Csomagszerkezet és árak (D29)”
- [`../Invoicing/own-invoicer/owner-decisions.md`](../Invoicing/own-invoicer/owner-decisions.md) (TD5, TD6, TD16, TD18, TD24, TD25, TD31, TD39, TD40)
- [`../Channels/owner-decisions.md`](../Channels/owner-decisions.md) (TD5, TD20)
- Nyilvános források (nem ellenőrzöttek): kiszervezettmarketing.hu, webespro.hu (Shoprenter 2026); quasa.io, subger.com (Billingo); szamlazz.hu/packages-and-prices; resend.com/pricing.
