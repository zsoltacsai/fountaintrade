# UI-tervezés és Finish-Gate átvizsgálás (`ui-finish-gate`)

> Forrás: `msitarzewski/agency-agents` (`design/design-ui-designer.md` + `design/design-ux-architect.md` + `design/design-ui-finish-gate-reviewer.md`), a FountainTrade 2.0 Vue 3 + Tailwind + Reka UI felületeire (és a 2. szakasz website/alkalmazás képernyőire) igazítva.

## Fókusz

Termékspecifikus, egységes tervezési rendszer (tokenek, hierarchia, sűrűség, világos/sötét mód), valamint szigorú szállítás előtti „Finish Gate” (`PASS` / `HOLD`), amely kiszűri a sablonos, bármelyik SaaS-ra ráhúzható felületeket.

## 1. Design Contract (tervezés / nagyobb UI-módosítás előtt)

Mielőtt képernyőt alakítasz ki vagy véleményezel, rögzítsd tömören:
- **Felhasználó és feladat:** ki használja a képernyőt, és mit akar befejezni?
- **Elsőként olvasandó objektum:** mi az az egy állapot, szám vagy tétel, amit a szem azonnal megtalál?
- **Elsődleges művelet:** mi a fő napi akció (és mi a ritka, de nagy kockázatú)?
- **Sűrűség és interakciós modell:** kompakt / kiegyensúlyozott / szellős (pl. kassza és raktártábla kompakt, beállítások kiegyensúlyozott, nyilvános landing szellős); táblázat, űrlap, szerkesztő vagy folyamatjelző.
- **Tiltott sablonok:** pl. egyforma súlyú dekoratív KPI-kártyák valódi döntési hierarchia nélkül, indokolatlan üveg/színátmenet-effektusok, asztali kártyák vak egymás alá pakolása mobilon az elsődleges státusz elrejtésével.

## 2. UI/UX alapok ellenőrzőlistája
- [ ] **Design tokenek és konzisztencia:** a projekt meglévő Tailwind/CSS változóit és komponenseit használjuk (`light` / `dark` / `system` tématámogatással); nincs ad-hoc szín- vagy térköz-káosz.
- [ ] **Információs hierarchia:** a tipográfiai méretek, kontraszt és térköz a felhasználói döntést követi (H1 → fő állapot/akció → másodlagos adatok), nem a komponenskönyvtár alapbeállítását.
- [ ] **Minden állapot kidolgozott:** alapértelmezett, hover, aktív, látható `:focus-visible`, tiltott, betöltési (skeleton), üres (hasznos következő lépéssel) és hibaállapot.
- [ ] **Többnyelvűség és rugalmasság (`ft-i18n`):** gombok és fejlécek elviselik a magyar/angol hosszbeli eltérést (`min-width`, sortörés tűrése), magyar szöveg tegező.
- [ ] **Jogosultság és flag-tudatosság:** a menü és műveletek a `usePermissions()` és `useFeatures()` alapján szűrtek, a rejtett elemek nem hagynak üres elválasztókat vagy törött rácsot.

## 3. Finish Gate döntés (`PASS` vagy `HOLD`)

Minden átvizsgálás végén explicit döntés:
- **HOLD**, ha: az első nézetben nem egyértelmű a fő objektum/művelet; sablonos díszítés elnyomja a munkafolyamatot; mobilon (`375–390px`) elveszik a kritikus státusz vagy szétcsúszik az elrendezés; hiányzik a töltési/üres/hiba/fókusz állapot; vagy az állított javulás nincs képernyő-állapottal igazolva. Minden `HOLD` ponthoz kötelező a konkrét módosítás és az ellenőrzési feltétel (milyen nézetben/méretben kell igazolni).
- **PASS**, ha: a felület a termék valós munkafolyamatát szolgálja, minden állapot és reszponzív töréspont ellenőrzött, és nincs indokolatlan sablon-alapértelmezés.
