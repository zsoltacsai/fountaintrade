# Nyugta/blokk kapcsoló és első beállítás-varázsló: terv

Állapot: 2026-12-19; minden szelet (A1, A2, B1–B4) beolvadt; a záró átnézés javításai és a varázsló platformszintű bekapcsolása (tulajdonosi döntés, 2026-12-19) PR-ban. Felelős: Onboarding. A terv két, egymástól függetlenül szállítható részből áll; a megvalósítás kis szeletekben, külön PR-okban megy.

## 1. Mit kért a tulajdonos

1. **Nyugta/blokk kapcsoló.** A Beállításokban bérlőnként ki-be kapcsolható: bekapcsolva a vásárlás utáni, megjelenített és nyomtatott bizonylaton „nyugta” szerepel, kikapcsolva „blokk”.
2. **Első beállítás-varázsló.** Új bérlő első belépésekor vezetett lépések az ilyen választásokhoz (cégadatok, ország és nyelv, bizonylat-típus, számlázó-mód, alap telephely). Ami a Core-ban vagy a modulokban már létezik, arra épül, nem másolja. Minden lépés kihagyható, és később a Beállításokban módosítható.

## 2. Alapelvek

- A kapcsoló **csak címke**. Nem változtatja a bizonylat tartalmát, a sorszámozást (`ReceiptNumberSequence`), az ÁFA-bontást és a NAV-hoz semmit nem küld: a `receipt-data.enyugta` modul továbbra is csak a lezárt napi nyugtaadat-jelentés a NAV felé, a kiállítás a POS-ból megy, e-pénztárgép nincs. A kapcsoló **nem kapcsolja be** az élő NAV-beküldést (`receipt-data.enyugta-submission`, `-production`, `RECEIPT_DATA_PRODUCTION_ENABLED` változatlanul kikapcsolt; az élesítés tulajdonosi döntés, `docs/modules/ReceiptData/production-checklist.md`).
- Az alapérték **kikapcsolt = „blokk”**, vagyis a mai működés minden meglévő bérlőnél változatlan marad.
- Modulhatár: modul csak a másik modul `Contracts` és `Events` névterét használja. A varázsló lépéseit ezért **nem a varázsló hívja a modulok belsejéből**, hanem a modulok adják át a saját lépésüket egy Core-szerződésen (3.2).
- Bérlő-izoláció mindenhol (`BelongsToTenant`, negatív cross-tenant teszt), expand/contract migráció üres `down()`-nal, BCMath (nincs float), hu/en paritás (tegező magyar), közös UI-komponensek (`PageContainer`, `PageSection`, `Heading`, űrlapelemek), reszponzív, világos/sötét, akadálymentes.
- Új funkció flag mögött, alapból KI. Kivétel (tulajdonosi döntés, 2026-12-19): a varázsló (`core.onboarding`) platformszinten alapból BE van (a `features.platform_defaults` listán, a `core.default-country` mintájára); a tárolt érték, a kikapcsolás is, felülírja. A blokk/nyugta kapcsoló a POS beállítás, a flagje nem a varázslóé.

## 3. A rész: nyugta/blokk kapcsoló (POS)

### 3.1 Tárolás és belépési pont

- Új bérlői beállításkulcs a meglévő `PosSettings`-ben: `pos.receipt.use_receipt_name` (logikai, alapból `0`). A `pos_settings` tábla bérlő-szűrt (`PosSetting` `BelongsToTenant`), ezért **nincs migráció**: egy új kulcs a meglévő sorszerkezetben.
- Belépési pont: a meglévő `GET/PUT /app/pos/settings` (`SettingsController`). Jogosultság `pos.settings.manage` (Tulajdonos, Vezető), csomag `entitlement:pos`. Új flag nincs: az alapérték a mai működést adja, a mező a már flaggel és jogosultsággal védett oldalra kerül.
- Módosítás auditja: a meglévő `pos.settings.updated` (`changed` kulcs).

### 3.2 Hatás

Egy kis, tisztán szöveges réteg dönti el a bérlő bizonylat-megnevezését (`DocumentKind`: `receipt_slip` = blokk, `receipt` = nyugta). A főnevet tartalmazó szövegek két változatban vannak (`lang/{hu,en}/document.php`), mert a magyar ragozás miatt nem elég egy helyőrző (`Blokk nyomtatása` / `Nyugta nyomtatása`, `blokkhoz` / `nyugtához`).

| Hol | Szelet |
|---|---|
| Online bizonylat oldal (belső és nyilvános token: cím, nyomtatás gomb, QR-felirat), eladás oldal és eladáslista gombjai, e-mail (tárgy, szöveg, gomb), súgószöveg | 1. |
| Offline kassza (PWA): a terminál-katalógus viszi a megnevezést, a bizonylat-nézet és a legutóbbi bizonylatok használják | 2. |

- Angolul mindkét változat „Receipt” (a „blokk” és a „nyugta” megkülönböztetés magyar jogi fogalom); a mai angol szövegek nem változnak.
- A tárolt, már kiküldött e-mailek és a bizonylat sorszáma nem változnak; a megnevezés mindig a megjelenítéskor érvényes beállítás.

### 3.3 Jogi megjegyzés (könyvelői kérdés, nem blokkoló)

A „nyugta” megnevezés a magyar szabályozásban adattartalmi követelményt is jelent. A kapcsoló nem állítja, hogy a nyomtatott bizonylat minden nyugta-tartalmi követelménynek megfelel; ennek ellenőrzése a `docs/modules/ReceiptData/production-checklist.md` nyitott könyvelői kérdései közé kerül (lásd a 6. pontot).

## 4. B rész: első beállítás-varázsló

### 4.1 Mire épül

| Terület | Ami már van | A varázsló szerepe |
|---|---|---|
| Cégadatok, kapcsolattartó, fizetési alapértékek | `TenantProfileService` (`/app/settings/tenant`, `core.tenant-settings`) | a szerkeszthető mezőket ugyanazon a szolgáltatáson át írja |
| Ország, nyelv, időzóna | `settings.default_country` (`DefaultCountrySettings`, `core.default-country`), `settings.locale`, profil időzóna; a bérlő országa és pénzneme regisztrációkor dől el és adatot hordoz | az alapértelmezett országot, a nyelvet és az időzónát állítja; a pénznemet csak megmutatja (utólagos váltása adatot érint, nem része) |
| Bizonylat-típus | az A rész beállítása | a lépés ugyanazt a beállítást írja |
| Számlázó-mód | az Invoicing tenant-szintű provider-beállítása és kulcskezelése, kapcsolat-teszttel | a lépés **mód-választás** (nincs még, külső szolgáltató, saját számlázó) és hivatkozás a meglévő beállító oldalra; kulcsot a varázsló nem kér és nem tárol |
| Alap raktár/telephely | Inventory telephelyek (`LocationDirectory`) | az első telephely létrehozása/kijelölése, ha még nincs |

### 4.2 Szerkezet

- **Core-szerződés** (`FountainTrade\Core\Contracts\Onboarding\OnboardingStep`, címke: `OnboardingStep::TAG`, mint a `RetentionRuleSource`): egy lépés kulcsa, sorrendje, címe és leírása (fordítási kulcs), a szükséges jogosultsága, flagje és csomag-funkciója, a mezői (szabály), `isRelevant()` (pl. a telephely lépés kimarad, ha már van telephely), `apply(Tenant, User, array $input)`. A modulok a saját providerükben címkézik fel a lépésüket, így a Core nem függ a modulokról. A szerződés a Core Architekt-hatáskörébe tartozik; a PR-ban jelölöm.
- **Állapot**: `core_onboarding_steps` (bérlő-szűrt: `tenant_id`, `step`, `status` `completed|skipped`, `actor_id`, `updated_at`; egyedi `(tenant_id, step)`) és a bérlő-szintű lezárás (`dismissed_at`) ugyanebben a táblában egy `_wizard` kulcsú sorként. Bővítő migráció, üres `down()`.
- **Belépési pont**: `GET /app/setup` (lista, haladás), `POST /app/setup/steps/{step}` (alkalmaz), `POST /app/setup/steps/{step}/skip`, `POST /app/setup/dismiss`. A kontroller vékony; a flag (`core.onboarding`), a jogosultság és a lépés saját feltételei a **szolgáltatásban** (`OnboardingWizard`) ellenőrzöttek, a JSON és az Inertia ugyanazon az úton.
- **Jogosultság**: nincs új jogosultság (a B1-ben döntve): az áttekintéshez `core.settings.view`, minden módosításhoz `core.settings.manage` (Tulajdonos); a lépések saját jogosultságát (pl. `pos.settings.manage`) is kérik, így aki egy lépéshez nem jogosult, azt látja de nem tudja alkalmazni.
- **Felület**: Vue oldal a közös komponensekkel (lépéslista, haladásjelző, egy lépés egy kártya, „Kihagyom” és „Mentés és tovább”), billentyűzettel és képernyőolvasóval használható; az áttekintő (`/app`) egy kártyán mutatja a hátralévő lépéseket. A lépéseket később a Beállításokból bárki a jogosultsága szerint ugyanúgy módosíthatja, a varázsló csak egy vezetett nézet.
- **Első belépés**: az `/app` egyszeri, megszakítható felajánlás (nem erőltetett átirányítás): a kártya látszik, és a bérlő tulajdonosa az első látogatáskor egyszer az `/app/setup` oldalra kerül (az „ajánlva” jelzés tárolt). A varázsló sosem blokkol.
- **Bekapcsolás**: `core.onboarding` flag a szeletek alatt alapból KI volt; tulajdonosi döntés alapján (2026-12-19) a `features.platform_defaults` listán van, tehát alapból BE minden bérlőnél. A tárolt érték (`ft:flag:disable core.onboarding --platform` vagy `--tenant=<id>`) felülírja. A varázsló sosem blokkol: minden lépés kihagyható, a bezárás és az újranyitás a Tulajdonosnak mindig elérhető.

### 4.3 Lépések (sorrend)

1. Cégadatok és kapcsolattartó (Core).
2. Ország és időzóna (Core; a bérlő nyelvét a lépés nem állítja: a felhasználó saját nyelvválasztója és az ország alapnyelve elég, külön szolgáltatás nincs hozzá).
3. Bizonylat-típus: nyugta vagy blokk (POS).
4. Számlázó-mód (Invoicing: mód-választás, hivatkozás a meglévő beállításra).
5. Alap telephely (Inventory).

## 5. Szeletek (kis PR-ok)

| # | Szelet | Tartalom | Kapuja |
|---|---|---|---|
| 0 | Terv | ez a dokumentum és a bejegyzés | docs |
| 1 | A1: kapcsoló és online megjelenés | `PosSettings` kulcs, beállító oldal, `DocumentKind`, `document.php` hu/en, bizonylat oldal, e-mail, eladás oldalak, tesztek (izoláció, jogosultság, paritás), POS docs | PR-jelzésre |
| 2 | A2: offline kassza | terminál-katalógus, PWA bizonylat-nézet, szolgáltatás-worker gyorsítótár | |
| 3 | B1: váz | `OnboardingStep` szerződés, állapot-tábla, szolgáltatás, útvonalak, flag, jogosultság, Core lépések (cégadat, ország/nyelv) | |
| 4 | B2: felület | Vue varázsló, áttekintő kártya, egyszeri felajánlás (új `OnboardingProgress` Core-szerződés az `app/` rétegnek) | |
| 5 | B3: modul-lépések | POS (bizonylat-típus), Inventory (telephely), Invoicing (mód-választás) | |
| 6 | B4: QA-javítások és dokumentáció | a két QA-javítás (első telephely, változatlan blokk/nyugta választás audit), pilot onboarding frissítése, modul-összesítő | beolvadt |
| 7 | Záró átnézés és bekapcsolás | a záró átnézés javításai (`can_manage`, kihagyás, fókusz), `core.onboarding` a `features.platform_defaults` listán (tulajdonosi döntés), Core 2.4.0 | PR-jelzésre |

Egyszerre egy nyitott PR; a szeletek egymásra épülnek, ezért sorban érkeznek. Minden szelet saját `changelog.d` és átadási bejegyzést kap.

## 6. Tesztelés

- Minden szeletnél PHPUnit (CI-ban fut; helyi Docker nincs): jogosultság-mátrix (jogosult / nem jogosult / más bérlő), flag ki → 404, negatív cross-tenant teszt (egy bérlő beállítása/állapota nem látszik és nem írható a másikban), audit, hu/en kulcs-paritás, szerver- és kliensoldali érvényesítés.
- Vue komponens-teszt a lépéslistára és a bizonylat-megnevezésre (vitest), `vp check` 80 oszlop, Pint, Larastan.
- Ami nincs kipróbálva (böngészős végigjátszás, valódi nyomtatás, valódi bérlő), a bejegyzésekben külön szerepel.

## 7. Tulajdonosi döntést igénylő kérdések

1. **Angol megnevezés.** Angolul a „blokk” és a „nyugta” egyaránt „Receipt”; elég így, vagy a kikapcsolt változat angolul legyen pl. „Sales slip”?
2. **Könyvelői ellenőrzés.** A „nyugta” felirathoz tartozó kötelező tartalmi elemek (és hogy a mostani bizonylat megfelel-e) a könyvelői kérdések listájára kerüljenek?
3. ~~**Varázsló alapértelmezése.**~~ Lezárva (tulajdonosi döntés, 2026-12-19): a varázsló alapból BE van minden új bérlőnek a `features.platform_defaults` listán; a tárolt érték felülírja.
4. **Első belépés.** Elég az egyszeri, kihagyható felajánlás és az áttekintő kártya, vagy kötelező „vezetett” első belépés kell?
5. **Pénznem.** A bérlő pénznemét a varázsló csak megmutatja (utólagos váltás adatot érint); elfogadható?
6. **Számlázó-mód.** A lépés csak módot választ és a meglévő beállító oldalra visz; kulcsot nem kér. Elég ez az első kiadásban?
