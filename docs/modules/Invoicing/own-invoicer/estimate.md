# Saját számlázó: ráfordítás-becslés és kritikus útvonal (megvalósítói becslés)

Állapot: **2026-12-13, megvalósítói becslés, nem terv és nem döntés.** Az OI0a kész (PR #232); hátravan 21 szelet (OI0b…OI20). A Tulajdonos sorrendje a TD45 válaszaiban: előbb a Gyártás (M10–M12), utána a pilot VPS-telepítés, és csak utána indul az OI0b; **ezt a Tulajdonos később felülírta (2026-12-13): minden fejlesztés párhuzamosan, külön szálakban fut, nem kell megvárni a VPS-telepítést, az OI0b és a további szeletek a kritikus útvonal szerint indulnak.** Az új döntés (TD45): a saját számlázó indulásnál a számlázási háttér, minden csomagban van, a havi keret Kezdő 50 / Üzlet 100 / Prémium 500.

## Szeletenkénti becslés (munkanap, egy ügynök, a QA-javítások nélkül)

A szeletek méretei a [`slices.md`](slices.md) szerintiek (S ≤ 1, M 1,5–2,5, L 3–4), a pont a becslés közepe. Az OI0a tényleges ráfordítása a becslésen belül maradt (egy munkamenet és egy QA-kör).

| Szelet | Méret | Nap (tartomány) | Megjegyzés |
|---|---|---|---|
| OI0b | M | 2 (1,5–2,5) | **a TD45 miatt bővül**: a saját számlázó minden csomagban, három keret (50 / 100 / 500); a Kezdő csomag a D29-cel (nincs Start) ütközik, tisztázandó (lásd lent) |
| OI1 | M | 2 (1,5–2,5) | modulváz, aktiválás, kiállítás előtti kapu |
| OI2 | L | 3,5 (3–4) | hézagmentes sorszám, változtathatatlan bizonylat; **TD9 blokkoló** |
| OI3 | S | 1 | PDF-motor mérése; **TD5** (új Composer-függőség) jóváhagyása kell |
| OI4 | L | 3,5 (3–4) | PDF, sablon, tárolás, előnézet |
| OI5 | M | 2 (1,5–2,5) | módosító és sztornó bizonylat |
| OI6 | L | 3,5 (3–4) | `invoicing-hu` váz, magyar profil |
| OI7 | L | 3,5 (3–4) | NAV-kliens alapja; **TD12 konkrét értékei blokkolnak** |
| OI8 | L | 3,5 (3–4) | NAV számla-XML sémaellenőrzéssel |
| OI9 | M | 2 (1,5–2,5) | kimenő sor és állapotgép |
| OI10 | L | 3,5 (3–4) | `manageInvoice`, eredménylekérdezés, elveszett tranzakció |
| OI11 | M | 2 (1,5–2,5) | tesztkörnyezeti mérés; **TD10 regisztráció blokkol**; a mérés a hamis NAV-ot is frissíti, ezért a hibajavítási kör hosszabb lehet |
| OI12 | M | 2 (1,5–2,5) | ellenőrzési export, tömeges PDF-export, dokumentáció |
| OI13 | M | 2 (1,5–2,5) | NAV-beküldés módosítóra és sztornóra |
| OI14 | M | 2 (1,5–2,5) | Core levél-szerződés és Resend-webhook (Architekt); független a NAV-ágtól |
| OI15 | L | 3,5 (3–4) | e-mail-kézbesítés; **TD26–TD28, TD33** |
| OI16 | L | 3,5 (3–4) | külföldi pénznem; **TD18** (halasztható, a magyar forintos indulást nem blokkolja) |
| OI17 | M | 2 (1,5–2,5) | USA-profil; **TD23** (halasztható) |
| OI18 | M | 2 (1,5–2,5) | határidő-figyelő, értesítés, kiállítás-tiltás; **TD13** |
| OI19 | M | 2 (1,5–2,5) | megfigyelhetőség, preflight, admin nézet, runbook |
| OI20 | M | 2 (1,5–2,5) | egyidejűségi és terheléses mérés, kötegelés |
| **Összesen** | | **≈ 53 (43–63)** | 8 L, 12 M, 1 S |

Ehhez jön a QA-kör: az eddigi tapasztalat szerint szeletenként egy javítási kör, ez +15–20% ráfordítás, vagyis **kb. 60–65 munkanap** (12–13 hét). A CI-ban egyszerre egy PR lehet, ezért a szeletek sorban mennek, a naptári idő a QA-várakozástól is függ.

**Ami nincs a 21 szeletben, de a TD45 (számlázási háttér indulásnál) miatt kell:** a platform saját előfizetési számláinak kiállítása a saját számlázóval (a Billing B9 `PlatformInvoiceIssuer` mögé, SZ12; korábban TD32: „az éles próba után”). Becslés: +3–4 nap (M–L szelet) a Billingben, és a D28 platform-megőrzés (13 év, Object Lock) **valódi S3-on kipróbálva**, ami ma nincs meg. A TD32 sorrendje (OI20 után) a TD45-tel megváltozik: ezt a Tulajdonos döntse el, és az OI20 elé vagy mellé kerül.

## Kritikus útvonal

Kódban (egy fejlesztő): OI0b → OI1 → OI2 → (OI3) → OI4 → OI5 → OI6 → OI7 → OI8 → OI9 → OI10 → OI11 → OI13 → OI12 → OI18 → OI19 → OI20. Az OI14–OI15 (e-mail), az OI16 (deviza) és az OI17 (USA) a NAV-ágtól független, beilleszthető vagy halasztható. A teljes ráfordítás ≈ 53 nap, mert egy ügynök dolgozik; a közbeeső szelet kihagyása nem rövidíti, csak a halasztható szeletek (OI16, OI17, szükség esetén OI15) elhagyása: ez kb. 9–11 nap.

**Mi blokkol, és mikor kell a válasz** (a napok az OI0b indulásától számítva, QA nélkül, a fenti sorrendben):

| Nap kb. | Blokkoló | Mit blokkol | Ki adja |
|---|---|---|---|
| 4 | **TD9** (sorszám formája, évenkénti újrakezdés, több tömb) | OI2 | Tulajdonos, **könyvelői megerősítéssel**; műszaki javaslat: egy tömb, `{előtag}-{év}-{6 jegy}` |
| 8 | **TD5** (új PDF-könyvtár függőség), TD15, TD22 | OI3 mérés, OI4 | Tulajdonos (a licenc megítélése jogi) |
| 14–17 | **TD8/TD21** szövegei (a TD8 megvan; a TD21 mentességi szövegeit a könyvelő hagyja jóvá, nem blokkol) | OI6 | könyvelő |
| 18 | **TD12 hátralévő része**: a konkrét `softwareId` érték, a fejlesztő adatai, a `contact@vendolum.com` postafiók létezése és olvasása | OI7 | Tulajdonos |
| 18 | TD11 (kétfaktoros kulcskezelés) | OI7 | Tulajdonos |
| 30 | **TD10**: a NAV teszt-regisztráció (technikai felhasználó, aláíró- és cserekulcs, titokkezelő úton) | OI11 (és az utána következő mérésre épülő javítások) | Tulajdonos |
| 30–40 | TD16 (elektronikus számla lenyomata) | OI10 | Tulajdonos, jogi |
| OI15 előtt | TD26, TD27, TD28 (megőrzés, alfeldolgozó), TD33 | OI15 | Tulajdonos, jogi (D5) |
| OI18 előtt | TD13 (kiállítás-tiltás 24 óra után) | OI18 | Tulajdonos, jogi |
| **éles indulás előtt** | TD14, TD19, TD29, TD30, TD31, **D5 (jogi), D6 (könyvelői), D17 (valódi visszaállítási próba)**, a valódi S3 Object Lock próba | az **élesítés**, nem a fejlesztés | Tulajdonos, jogász, könyvelő |

A fejlesztés tehát nem a külső válaszokon áll meg, kivéve a fenti napokat; **a TD45 szerinti indulás viszont a jogi és könyvelői válaszokon és a NAV tesztmérésen múlik**, és ezek átfutási ideje nem becsülhető a kódból. Ha ezek a fejlesztés végéig nem érkeznek meg, a kész funkció flag mögött vár. Javasolt: a TD9, a TD5 és a TD12 kérdéseit a Gyártás és a VPS-telepítés ideje alatt előre eldönteni, hogy az OI0b indulásakor ne legyenek útban; a TD10 regisztrációját, a jogi és a könyvelői átnézést (D5, D6) ugyanekkor elindítani, mert ezek átfutása a leghosszabb.

## A TD45 válaszai (2026-12-13, az orchestrátortól)

1. **Kezdő csomag:** új csomag, kulcs `starter`, 5 990 Ft/hó nettó, 1 felhasználó fix, nincs AI, 1 WooCommerce-csatorna, 100 rendelés/hó. A régi ingyenes `start` sor nem publikus marad, attól független.
2. **Keretek csomagonként (számla + e-mail/hó):** Kezdő 50 + 50, Üzlet 100 + 100, Prémium 500 + 500. Túllépés a TD25 szerint: figyelmeztet és enged, a keret háromszorosa felett blokk; sztornó és módosító mindig kiállítható. A csomagtáblát a D29 szál építi; a korlátkulcsok neveit (pl. `invoices_per_month`, `invoice_emails_per_month`; a tervben `own_invoices_per_month` szerepel) **az OI0b előtt egyeztetni kell vele**.
3. **Éles NAV a platform-bérlő számláihoz:** csak a TD31 szerinti írásos tulajdonosi jóváhagyással és a jogi/könyvelői válaszok után; a pilot (D16) számlakiállítás nélkül fut.
4. **Sorrend:** előbb a Gyártás (M10–M12), utána a pilot VPS-telepítés, utána az OI0b (felülírva: a fejlesztés párhuzamosan, külön szálakban fut, az OI0b nem várja meg a VPS-telepítést; az OI0b csomag- és korlátkulcs-része a D29 szálon készül, az OI0b Invoicing-specifikus része külön PR). A platform saját előfizetési számlái (Billing B9, SZ12, TD32) a 21 szelet után külön szeletként jönnek (+3–4 nap), nem előtte.

Hatás a becslésre: az OI0b a `starter` csomag felvételével nem nő érdemben (a csomagtáblát a D29 szál építi, az OI0b csak a korlátkulcsokat és a modulbesorolást köti hozzá); a 21 szelet összege változatlanul ≈ 53 nap (43–63), a külön SZ12 szelettel ≈ 56–57.
