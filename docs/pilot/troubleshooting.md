# Mit tegyek, ha… (pilot bérlőknek és az üzemeltetőnek)

Állapot: 2026-12-12. Rövid, helyzet szerinti lap a pilot bérlő tagjainak és az üzemeltetőnek. A leírások a kódból és a modul-dokumentációból készültek; **valódi pilot bérlőn egyik sincs végigjátszva**. Ahol a megoldás kézi üzemeltetői műveletet kér, de annak lépései nincsenek kipróbálva, ott ez ki van mondva.

## 0. Hová fordulj, és mit írj

- A támogatási elérhetőség és a bejelentés rendje: a pilot bérlő a bevezetéskor kapja meg az Üzemeltetőtől (a támogatási cím a Tulajdonos döntése, [`../operations/owner-decisions.md`](../operations/owner-decisions.md) D7). Amíg a hibaoldalon nincs támogatási cím, a bérlő a kapott elérhetőségre ír.
- **Mindig írd le:** mit akartál csinálni, mit láttál (a képernyő szövege), mikor (dátum, óra), melyik böngésző vagy eszköz, és ha van: a **hibahivatkozást**.
- **Hibahivatkozás:** ha a rendszer „valami hiba történt” oldalt ad (5xx), az oldalon egy **hivatkozási kód** látszik. Ez ugyanaz a kód van az üzemeltető naplójában, vele a hiba azonnal megtalálható. A kódot másold ki, a hibaoldal képernyőképe is jó.
- **Adatot, jelszót, helyreállító kódot soha ne írj a bejelentésbe.**

## 1. Nem érkezik meg a megerősítő vagy a meghívó e-mail

| Ellenőrizd | Teendő |
|---|---|
| a levél a **spam** mappában van-e | jelöld megbízhatónak a feladót |
| az e-mail-cím **helyesen** van-e megadva | a meghívót a Meghívók menüben (`/app/invitations`) **újra lehet küldeni** vagy **vissza lehet vonni** és újat küldeni; a regisztrációnál a megerősítő levél újraküldhető |
| a meghívó **lejárt-e** | a meghívó **7 napig** érvényes; lejárt hivatkozás 410-et ad: új meghívót kell küldeni |
| másik fiókkal fogadtad el | a meghívó csak arra a címre szól, amelyre küldték (403 „másik e-mail-címre szól”): lépj ki, és a meghívott címmel lépj be |
| a hivatkozást már használták | az felhasznált hivatkozás 410-et ad: új meghívó kell |

**Üzemeltetőnek:** ha egyetlen levél sem megy ki, a levélküldés beállítása hibás: `ft:preflight` `mail-*` ellenőrzései, a `failed_jobs` tábla (a `SendResendMessage` rekordjai, a hibakód szerint: [`../operations/email.md`](../operations/email.md) hibatáblája), SPF/DKIM/DMARC. A pilot bérlő **nem tud regisztrálni**, amíg a levélküldés nem működik. A sikertelen levél tartalmat hordoz: a `failed_jobs` rekordját nem küldjük tovább, és nem másoljuk be a bejelentésbe.

## 2. Elveszett a hitelesítő alkalmazás vagy a helyreállító kód (2FA-kizárás)

1. **Van helyreállító kódod:** a belépésnél a „helyreállító kód” mezőbe írd be (egyszer használható, 8 db van; elfogyása előtt kérj újat a biztonsági oldalon: `/app/settings/security`).
2. **Nincs helyreállító kódod, de van másik Tulajdonos:** a másik **Tulajdonos** a Tagok oldalon (`/app/members`) visszaállíthatja a kétlépcsős azonosításodat (jelszó-megerősítéssel); a következő belépésnél újra beállítod.
3. **Vezető kizáródik:** a Tulajdonos vagy egy másik, a tagot kezelni jogosult tag állíthatja vissza (a Tulajdonost csak Tulajdonos).
4. **Az egyetlen Tulajdonos zárta ki magát, kód nélkül:** nincs önkiszolgáló út, és más tag sem tudja visszaállítani. Ez **üzemeltetői, kézi művelet**: a platform-admin visszaállító felület a 2.3 mérföldkőig nincs meg ([`../security/two-factor.md`](../security/two-factor.md)); **a kézi lépések nincsenek dokumentálva és kipróbálva** (nyitott pont). Megelőzés: **minden pilot bérlőnél legyen második Tulajdonos** (a Tulajdonos-kinevezés csak Tulajdonostól, tulajdonosátadással megy: `POST /app/members/{id}/ownership`, jelszó-megerősítéssel; a kinevezés pontos hatása a meglévő Tulajdonosra **ellenőrizendő**), és a helyreállító kódok a jelszókezelőben legyenek.
5. A visszaállított tag már bejelentkezett munkamenetei a lejáratukig (alapból 120 perc) élnek.

## 3. A rendszer hibaoldalt ad (5xx)

- A hibaoldalon látszó **hivatkozási kódot** küldd el (0. pont). Ez nem személyes adat, és nem a hiba részleteit mutatja.
- Ne próbálkozz sokszor újra egy **fizetési, számlázási vagy készletmozgató** művelettel: előbb nézd meg a listában, létrejött-e (a duplikált kiállítás vagy eladás elkerülhető).
- **Üzemeltetőnek:** a hivatkozási kód a naplóban és a hibafigyelőben (ha be van kapcsolva: [`../operations/error-reporting.md`](../operations/error-reporting.md)) ugyanaz; a `/health/ready` és a `ft-monitor` állapota; a lépések a [`../operations/routine.md`](../operations/routine.md) „riasztás esetén” része szerint.

## 4. Offline kassza: nem szinkronizál, zárolt, ütközés

A szabályok a Kassza offline PWA-jára vonatkoznak (`pos.offline` flag a bérlőn, [`../modules/Pos/details.md`](../modules/Pos/details.md)).

| Tünet | Ok és teendő |
|---|---|
| az eszköz „zárolt”, nem enged eladni | a **12 órás szabály**: az utolsó szerverkapcsolat óta 12 óra telt el, vagy az eszköz órája több mint 1 percet visszaugrott; az első kapcsolatig is zárolt. **Teendő:** kapcsolódj a hálózatra; a szinkron közben is megy. Az utolsó órában figyelmeztet |
| 401 / „érvénytelen eszköz” | a token visszavont vagy lejárt: a Vezető az eszközök oldalán (`/app/pos/devices`) **új 8 karakteres párosítókódot** ad (15 percig érvényes, egyszer használható); az **ugyanazon eszköz újrapárosítása megtartja a függő eladásokat és a számlálókat**, másik eszköz párosítása függő sor mellett tiltott |
| a függő sor nem ürül | a szinkron nem fut (nincs kapcsolat, vagy a `pos.offline` flag kikapcsolva: 404). Az eladások **nem vesznek el**: a sor az eszközön marad |
| ütközés | a szerver az ütköző eladást a **Kassza → Ütközések** oldalra (`/app/pos/conflicts`) teszi, ok szerint: lezárt nap, 12 órás ablak túllépve, az óra a jövőben/múltban, ismeretlen ÁFA-kulcs, nyugtaszám-ütközés stb. A Vezető/Tulajdonos az elfogadható okoknál **elfogadja**, a többit **megjegyzéssel elutasítja**. Az elutasított eladás nem kerül a könyvekbe: a készletet és a kasszát kézzel kell rendezni |
| ugyanaz az eladás kétszer jön | az ismételt küldés idempotens (`client_uuid`), a második válasz „replayed”, nem készül második eladás |

## 5. Import-hiba

Lásd az [`import-switchover.md`](import-switchover.md) 5. pontját (ékezetek, hiányzó nullák, hibás sorok, elakadt futás, lejárt fájl) és a 6. pontot (visszavonás).

## 6. Számlázási, NAV- vagy szolgáltatói hiba

A pilot **számlakiállítás nélkül indul** (D16), a számlákat a szolgáltató saját felülete adja; a NAV- és számlázó-kapcsolat éles használata külön kapu ([`../operations/go-live-checklist.md`](../operations/go-live-checklist.md) 6. pont). Ha mégis számlázást próbálnak:

- **„Bizonytalan” (`uncertain`) számla:** a szolgáltatói válasz ismeretlen volt. **Ismételt küldés előtt egyeztetni kell a szolgáltatóval** (a számla létrejött-e); a sorfeladat újraindítása nem jelenthet második számlát, a rendszer ezt védi. A végleges szolgáltatói elutasítás után a számla piszkozatba áll vissza (900 s türelmi idő után).
- **A PDF nem érhető el azonnal:** az archiválás újrapróbálkozik (legfeljebb 5 próba, növekvő várakozással); ha nem sikerül, a PDF a szolgáltató felületén kereshető (**ellenőrizendő**, hogy a pilot szolgáltatójánál így van-e).
- **NAV-hiba:** az éles NAV-kapcsolat a pilotban **nincs bekapcsolva** (sandbox); a NAV-hibakódok kezelése és a bérlői teendő **nincs kipróbálva**, ezért a hibát az üzemeltetőnek kell jelezni a hibahivatkozással és a kapott üzenettel.
- Üzemeltetőnek: [`../modules/Invoicing/`](../modules/Invoicing/) leírás és a hibahivatkozás.

## 7. A lap nem tartalmazza

- Támogatási szint, válaszidő-cél és felelős: a visszajelzési csatornához tartozik (`feedback.md`, ha a PR beolvadt), a vállalt válaszidő Tulajdonosi döntés (D7).
- Adatvesztés, számlázási hiba esetén az **azonnali teendő**: az érintett művelet leállítása, az Üzemeltető értesítése a 0. pont szerint, és a mentés-visszaállítási döntés ([`../operations/backup-restore-runbook.md`](../operations/backup-restore-runbook.md)); ezt nem a bérlő hajtja végre.
