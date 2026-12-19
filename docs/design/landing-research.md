# Vendolum kezdőoldal: elemzés és döntések

Állapot: 2026-12-19, szerző: Design. Az oldal: `GET /` és `GET /{hu|en}` (`resources/js/pages/Welcome.vue`, `resources/js/components/marketing/`). A módszer az `agency-agents` UI-, UX-kutató és (a bérlős regisztrációs szemlélethez) architekt szerepének útmutatója szerint: előbb kutatási kérdés és bizonyíték, aztán döntés, a hatás mérése; a repo szabályai erősebbek.

## 1. A mostani állapot (a változtatás előtt)

**Ami jó:** a márka-tokenek (Cobalt/Navy/Mint, Inter, világos/sötét) következetesek; a szemantikus címhierarchia, a „ugrás a tartalomra” link, a fókuszgyűrű, az `aria-label`-es kapcsolók, a hu/en paritás és a saját SVG-logó megvan; nincs külső betöltés, nincs kép.

**Hiányosságok:**

| # | Terület | Megfigyelés |
|---|---|---|
| H1 | Igazság | A funkciók és a hero olyat állítottak, ami a kódban nincs vagy alapból ki van kapcsolva: törzsvásárlói program, kupon, ajándékutalvány (nincs ilyen modul), „a számla adatai mennek a NAV-nak” és Számlázz.hu (az élő számlázás kikapcsolt, `invoicing.own-invoicer-live`), WooCommerce rendelés-szinkron (csak `verify` és terméklista), AI Copilot és Marketplace kiegészítő (flag mögött, alapból ki), „kipróbált visszaállítás” (nincs igazolva). |
| H2 | Árak | A mutatott árak (3 990 / 7 990 / 14 990 Ft, „Start”, 11 havi éves díj, 14 napos próba) eltérnek a D29 döntéstől (Kezdő 5 990, Üzlet 12 990, Prémium 24 990 Ft nettó, éves = 10 hó, 30 napos próba), és élő árként jelentek meg, miközben a fizetés nem él. |
| H3 | Navigáció | Mobilon (lg alatt) nem volt menü: a szakasz-hivatkozások eltűntek, a regisztráció gomb sm alatt rejtve. A Biztonság szakasz nem volt a menüben. |
| H4 | Téma | A nyilvános oldalon nem volt sötét/világos váltó (csak a rendszerbeállítás). |
| H5 | Bizalom | Nincs ügyfélvélemény (és nem is lesz kitalálva); a bizalmi blokk jogi jellegű állításokat tett (GDPR, mentés), a konkrét, ellenőrizhető tények (elkülönített munkaterület, 2FA, passkey, szerepkörök) hiányoztak. |
| H6 | Konverzió | Nincs „hogyan működik”, nincs GYIK, nincs átlátható állapotjelzés („kész” és „készül”); az előnézet kitalált számai nem voltak jelölve példaadatként. |
| H7 | Olvashatóság | Az előnézetben 10–11 px-es szövegek. |
| H8 | Lábléc | Egy sor jogi hivatkozás; nincs termék/cég oszlop, nincs kapcsolat-hivatkozás. |
| H9 | SEO | Csak `title` és `description`; nincs Open Graph. |

## 2. Hasonló szolgáltatók (források és minták)

A lapokat 2026-12-19-én töltöttem le egyszerű HTTP-lekéréssel (a böngészővel renderelt részek hiányozhatnak); egyik oldal sem tiltotta a lekérést. Az adatok a letöltéskori állapotot mutatják, külső felhasználás előtt ellenőrizendők.

| Szolgáltató (forrás) | Hero üzenet | Érték-blokkok | Bizonyíték / bizalom | Árazás | CTA | Navigáció és lábléc |
|---|---|---|---|---|---|---|
| Katana ([katanamrp.com](https://katanamrp.com/), [árak](https://katanamrp.com/pricing/)) | „Inventory that runs itself” (kimenet-alapú) | rendelés, készlet, gyártás egy rendszerben; integrációk; GYIK | „1 600+ vállalkozás”, 4,5/5 pontszám | Ingyenes csomag (30 SKU, kártya nélkül) + egyedi „Advantage” | „Get started”, demó foglalás | termék-almenük, iparágak; lábléc: termék, iparág, erőforrás |
| Zoho Inventory ([zoho.com/inventory](https://www.zoho.com/inventory/), [árak](https://www.zoho.com/inventory/pricing/)) | „Manage inventory and fulfill orders – the right way” | funkció-lépcső, integrációk, mobilappok | „Trusted by successful companies”, ügyfélsztorik | többszintű táblázat, ingyenes csomag | „Sign up – it’s free”, demó-fiók, „no credit card, cancel anytime” | Features/Solutions/Pricing/Integrations; sok oszlopos lábléc |
| Odoo ([odoo.com](https://www.odoo.com/), [árak](https://www.odoo.com/pricing)) | „All your business on one platform.” | alkalmazás-rács, „native AI” | 100k+ fejlesztői közösség | „11,90 €/hó minden alkalmazásra”, felhasználó-csúszka | „Start now – it’s free” | Apps menü; közösség- és cég-oszlopok |
| Billingo ([billingo.hu](https://www.billingo.hu/), [árak](https://www.billingo.hu/arak)) | „Online számlázó és elektronikus nyugtázó.” (kategória-címke, magyarul) | célcsoport-oldalak (szabadúszó, induló, katás, könyvelő), integrációk | NAV-kompatibilitás hangsúlya, tudástár | 5 szint Free/Basic/Standard/Pro/Business, havi–éves váltó (éves kedvezménnyel), „+ ÁFA” jelölés | „Használd ingyen”, „Demo kipróbálása” | Megoldások/Funkciók/Integrációk/Árak/Tudástár; lábléc: célcsoportok, jogi dokumentumok, panaszkezelés, impresszum |
| Számlázz.hu ([szamlazz.hu](https://www.szamlazz.hu/)) | „Számlázz és nyugtázz online” | számlázás, NAV-adatszolgáltatás, API, nyugta | „900 000+ vállalkozás” | külön árak oldal, ingyenes belépő | „Regisztrálok ingyen”, „Kipróbálom a demót” | hosszú funkció-menü; lábléc: ÁSZF, impresszum, adatvédelem, süti-beállítások |
| Shopify POS ([shopify.com/pos](https://www.shopify.com/pos)) | „The POS for endless growth” | egységes bolt+online, hardver, váltás-útmutató, GYIK | „99,9% platform-rendelkezésre állás”, nagymárkák | külön oldal | „Start for free”, „Get in touch”, demó | globális menü; régió- és nyelvválasztó a láblécben |
| Lightspeed ([lightspeedhq.com](https://www.lightspeedhq.com/pos/retail/)) | „Retail POS system & payments” | több telephely, nagykereskedelem, integrációk, GYIK | „100+ országban” | havi ár USD-ben („Core 149 USD/hó”), ajánlatkérés | „Free trial”, „Request a quote” | üzlettípus-menü (ágazati oldalak) |
| Cin7 ([cin7.com](https://www.cin7.com/)) | „Inventory Management Software for Modern Sellers” | integrációk (700+), B2B portál | ügyfélvélemények, „#1 300+ jelentésben” | árak oldal | demó + ingyenes próba | termék/iparág lábléc |
| SumUp ([sumup.com](https://www.sumup.com/en-gb/)) | „Get out here. Get SumUp.” | termékek mix-and-match | „4 millió vállalkozás” | tranzakciós díjak sávosan | „Sign up”, árajánlat | termék + üzlettípus, ország-lista |
| MiniCRM ([minicrm.hu](https://www.minicrm.hu/)), Kulcs-Soft ([kulcs-soft.hu](https://www.kulcs-soft.hu/)) | hazai viszonyítás: „Piacvezető CRM”, „Vezető szoftverek kkv-knak” | képzések, tudásbázis | telefonszám és e-mail a láblécben | „kérj árajánlatot” | „Regisztrálok ingyen”, „Ajánlatot kérek” | tudásbázis, ÁSZF, adatkezelés |

**Minták, amelyeket átvettünk:** kimenet-alapú hero; kategória + célcsoport a first fold-ban; „hogyan működik” és GYIK; átlátható, havi–éves váltós árazás nettó/ÁFA jelöléssel; több CTA-szint (elsődleges fiók, másodlagos demó, vállalati ajánlatkérés); sok oszlopos lábléc jogi oszloppal és kapcsolattal; integrációk külön, állapottal.

**Amit szándékosan nem veszünk át:** számok és értékelések („1 600+ vállalkozás”, „4,5/5”): nincs ilyen igazolt adatunk; ügyfélsztorik és logók; „ingyenes csomag”, „kártya nélkül, bármikor lemondható” mint élő állítás; ágazati oldalak (még nincs tartalom).

## 3. Döntések (rövid ADR-ek)

1. **Állapot-őszinteség (módosítva 2026-12-19, tulajdonosi döntés).** A feature flag mögötti képességek (saját számlázó, csatlakozók, AI készletelemzés, offline kassza, nyugta/blokk) tényként, de csak a kód által igazolt tartalommal szerepelnek, nincs „hamarosan” csoport. Nincs abszolút állítás, és nincs olyan szabályozói megfelelés, integrációs lefedettség vagy eredmény, amely a repóban nincs bizonyítva: a számlázásnál nem szerepel a NAV-adatszolgáltatás, a csatlakozóknál nem szerepel a rendelés-szinkron (a WooCommerce csatlakozó ma csak ellenőriz és listáz), az AI csak javasol. A funkció-lista jelzi, hogy egyes képességeket a bevezetéskor kapcsolunk be. Az `EntryPointsTest` az alapot nélkülöző állításokat (Számlázz.hu/Billingo, GDPR, törzsvásárlói, kupon, mentés, 14 nap …) tiltja.
2. **Hero.** „Kassza és készlet egy helyen.” (a számlázás kikerült a címből, mert még nem él). Alcím: a valódi képességek. A jegyzet kimondja a korai hozzáférést. Elsődleges CTA: „Fiók létrehozása” (regisztráció), másodlagos: „Bemutató kérése”.
3. **Árak = a végleges megállapodás (tulajdonosi döntés, 2026-12-19).** Kezdő 5 990, Üzlet 12 990, Prémium 24 990 Ft nettó/hó; éves = 10 hó („2 hónap ingyen”); EUR 16,90 / 34,90 / 67,90 €; Vállalati: ajánlatkérés. Nincs „előzetes” jelölés. Próbaidő nincs, a szövegek nem említik. A megjegyzés semleges: a csomagot regisztrációkor választod, a díjat havi vagy éves fizetéssel rendezed (tulajdonosi pontosítás: a Stripe beállítása folyamatban; konkrét fizetési módot és számlázási állítást nem írunk, amit a Billing modul nem igazol). Az adat egy helyen van (`plans.ts`) és tesztelt (`plans.test.ts`).
4. **Bizalom bizonyíték nélküli vélemények helyett:** ellenőrizhető tények (elkülönített munkaterületek, 2FA és passkey, szerepkörök, hu/en) és a jogi dokumentumok „tervezet” állapotának nyílt jelzése. Mentésről és GDPR-megfelelésről nem állítunk semmit.
5. **Navigáció:** mobil menü a meglévő `Sheet` komponenssel (fókuszcsapda, Esc), 5 szakasz-hivatkozás, téma- és nyelvváltó mindig látszik; GYIK a meglévő `Collapsible` komponenssel (billentyűzetről kezelhető, `aria-expanded`).
6. **Vizuális nyelv:** változatlan tokenek (Cobalt akcent, Mint csak jel/háttér), 12 px alatti szöveg nincs, az előnézet „Példaadatok” felirattal; a „Hogyan működik” sáv a kártya-szín háttérrel tagolja az oldalt; nincs animáció, nincs külső erőforrás.
7. **Bérlős regisztráció (architekt-szemlélet):** a lépések a valós bevezetést tükrözik (munkaterület és megerősített e-mail, kötelező tulajdonosi 2FA, törzsadat-import próbafuttatással, egy próbanap, utána átállás). A regisztrációs űrlap csomagot választat, és a választott csomagot fizetés nélkül rendeli a bérlőhöz (`TenantRegistrationService`); a modulok bérlői flagjeit (import, vonalkódos kassza, meghívás, audit napló) az üzemeltető kapcsolja be (`docs/pilot/onboarding.md` 5. lépés). Ezért a hero „korai hozzáférés” jegyzetet kap, a funkció-lista pedig jelzi, hogy egyes képességeket a bevezetéskor kapcsolunk be. A beszerzés és a több felhasználó az Üzlet csomagtól jár (az árazási megjegyzés mondja).

## 4. Állítás-nyilvántartás (mit állít a nyilvános szöveg, és mi igazolja)

| Állítás | Forrás a repóban | Megjegyzés |
|---|---|---|
| Kassza: katalógus, kézi tétel, vonalkód, készpénz/kártya rögzítés, visszavétel, napi zárás | `modules/Pos` (`pos.sales.*`, `pos.returns.manage`, `pos.closings.*`, `pos.barcode-sale`), `modules/Cash` | a vonalkódos kassza bérlői flag mögött; a kártya csak rögzítés, nem terminál |
| Készlet telephelyenként, átvezetés, leltár, alacsony készlet; áruátvétel | `modules/Inventory`, `modules/Purchasing` | beszerzési rendelés flag mögött, a szöveg nem említi |
| Termékek, változatok, vonalkód, nettó/bruttó ár, ÁFA-kulcs; vevők, beszállítók | `modules/Catalog`, `Customers`, `Purchasing` | |
| CSV/Excel import, előnézet, próbafuttatás | `modules/Import` (I1, I2, I6) | nyitó számla és egyenleg nem importálható (`docs/pilot/import-switchover.md` 7.) |
| Riportok CSV-exporttal | `modules/Reports` | |
| Szerepkörök, jogosultságok, audit napló, meghívás | `modules/Core` (`core.audit-log`, `core.invitations`) | bérlői flagek |
| Kötelező tulajdonosi 2FA, passkey | `docs/pilot/onboarding.md` 3. lépés, `ManagePasskeys.vue`, Fortify | |
| Elkülönített munkaterületek | `ft-tenancy`, bérlő-elkülönítési tesztek | |
| Saját számlázó (magyar profil, NAV-adatszolgáltatás, PDF, e-mail), csatlakozók (WooCommerce, Shopify, PrestaShop, Allegro; rendelések, feed), offline kassza, nyugta/blokk, AI készletelemzés | `Invoicing*`, `Channels*`, `pos.offline`, `modules/Ai` | flag mögött, bevezetéskor kapcsolva; jelen idejű állítás tulajdonosi döntésre (2026-12-19); az éles NAV-kapcsolat és a csatlakozónkénti rendelés-szinkron lefedettsége nem igazolt, megfelelőségi állítás nincs |
| Árak, éves = 10 hó, EUR-árak | `docs/operations/owner-decisions.md` D29, tulajdonosi döntés 2026-12-19 | végleges; próbaidő nincs; a szöveg csak csomagválasztást és havi/éves fizetést állít |

## 5. Akadálymentesség, teljesítmény, i18n

- Szemantika: egy `h1`, szakaszonként `h2`, kártyánként `h3/h4`; `nav` landmarkok névvel; a „Hogyan működik” `ol`; a státusz szöveggel jelenik meg (nem csak színnel).
- Billentyűzet: a menü `Sheet`-je fókuszt fog és Esc-re zár; a GYIK-gombok és a váltó fókuszgyűrűt kapnak; a mozgás `motion-reduce` alatt kikapcsol.
- Kontraszt: a meglévő tokenpárok (Steel `#64748B` Soft White-on 4,6:1, Mint csak jel/háttér, sötét módban `#94A3B8`).
- Teljesítmény: nincs új függőség, kép vagy külső betöltés; az új szakaszok statikus adatok, a GYIK-tartalom a reka `Collapsible`-lel.
- i18n: minden szöveg `lang/hu.json` és `lang/en.json` alatt, tegező magyar; az EUR/HUF a nyelvből jön.
- Futtatva: `vp fmt --check`, `vp lint`, `vitest` (`plans.test.ts`), `vue-tsc` (csak a hiányzó generált `@/routes` hibázik a szerkesztő gépen), böngészős kirajzolás 360/768/1440 px, világos és sötét, hu és en (tervezői előnézet, `landing-preview/`). **Nem futott:** PHPUnit, Larastan, `ft:i18n:check` (nincs Docker; a CI-ban), képernyőolvasós és Lighthouse-mérés.

## 6. Tervezői előnézet

| | |
|---|---|
| ![Asztali, világos, hu](landing-preview/desktop-light-hu-top.png) | ![Asztali, sötét, en](landing-preview/desktop-dark-en-top.png) |
| ![Mobil, világos, hu](landing-preview/mobile-light-hu-top.png) | ![Mobil, sötét, en, árak](landing-preview/mobile-dark-en-pricing.png) |

A képek az Inertia nélküli előnézeti keretből készültek (a süti-sáv a keret miatt látszik).

## 7. Nyitott tulajdonosi kérdések

| # | Kérdés | Alapértelmezés most |
|---|---|---|
| O1 | Szlogen és hero cím jóváhagyása („Kassza és készlet egy helyen.”, a „Clarity in commerce.” marad a láblécben). A számlázás visszakerül a címbe, ha él. | a mostani |
| O2 | Döntve (2026-12-19): a regisztráció nyitott, a „Fiók létrehozása” CTA marad. | lezárva |
| O3 | Döntve (2026-12-19): az árak véglegesek, próbaidő nincs. | lezárva |
| O4 | Jogi: impresszum / szolgáltatói adatok (a `config/legal.php` helyőrzői kitöltetlenek, ezért nincs impresszum-hivatkozás), ÁSZF/adatkezelés „tervezet” jelzés. | nincs hivatkozás |
| O5 | Mit állíthatunk adattárolásról (régió), mentésről és adatvédelemről a jogi átnézés után? | nem állítunk |
| O6 | Valódi bizonyíték: pilot-ügyfél engedélyével idézet/logó, mért adatok. | nincs |
| O7 | Hardver-kompatibilitási lista (vonalkód-olvasó, nyomtató) és az „offline kassza” dátuma. | nincs említve |
| O9 | Döntve (2026-12-19): a NAV-adatszolgáltatás és a rendelés-szinkron jelen időben szerepel (fejlesztés alatt álló termék); konkrét jogi/megfelelőségi állítás nem, mert a kód nem igazolja. | lezárva |
| O8 | Hreflang/canonical, Open Graph kép és a közösségi megosztási előnézet: az Inertia `Head` kliensoldalon ír (nincs SSR), ezért az OG címkék a robotokhoz csak szerveroldali (Blade) szelet után jutnak el. | kliensoldali OG címkék, hatástalanok a megosztásnál |

## 8. Következő szeletek

1. (ez a PR) tartalom-igazítás, új szakaszok, mobil menü, téma, lábléc, árak D29 szerint, tesztek.
2. Hreflang/canonical és strukturált adat szerveroldalon (O8), Lighthouse-mérés CI-ban.
3. Jogi/impresszum hivatkozás (O4), amint a tartalom elkészül; a fizetési módok és számlázási részletek állítása csak a Billing modul igazolása után.
