# Visszajelzési és hibabejelentési csatorna (pilot)

Állapot: 2026-12-12. Hová írhat a pilot bérlő hibával vagy kéréssel, mit adjon meg, és hogyan dolgozza fel az üzemeltető. **A támogatási cím a Tulajdonos döntése szerint `contact@vendolum.com`** ([`../operations/owner-decisions.md`](../operations/owner-decisions.md) D7: a támogatás e-mailen történik); a cím konfigurációból jön, a postafiók létezését és kézbesítését a beállításkor ellenőrizni kell. **A vállalt válaszidő még a Tulajdonos jóváhagyására vár** (a 4. pont javaslata). Ami ezen a lapon **javaslat**, annak jelölve van; az alkalmazásban megvalósított rész a 2. pont. A csatorna **valódi pilot bérlővel nincs kipróbálva**.

## 1. A csatorna

| Mi | Hogyan |
|---|---|
| bejelentés | **e-mail** a támogatási címre (a cím konfigurációból jön, 2. pont); a bérlő a hibaoldalról egy kattintással indíthatja, a tárgyban a hibahivatkozással |
| belső követés | az üzemeltető minden bejelentésből **privát hibajegyet** nyit (a tár privát; a bérlő adata és a hibahivatkozás nem nyilvános helyre kerül) |
| alkalmazáson belüli űrlap | **nincs** (új tábla, jogosultság, megőrzés, audit: nem a pilot indulásához kell; [`../operations/pilot-readiness-gap-analysis.md`](../operations/pilot-readiness-gap-analysis.md) d3) |
| telefon, üzenetküldő | nem hivatalos csatorna (nem követhető) |

## 2. A hibaoldalon megjelenő cím (megvalósítva, alapból rejtett)

- A `SUPPORT_EMAIL` környezeti változó (`config/platform.php` `support_email`; a `compose.prod.yaml` átadja) tölti ki. **Üresen vagy érvénytelen címmel az oldalon semmi nem jelenik meg.** Érvényes az egyetlen, egyszerű cím (betű, szám, `.`, `_`, `+`, `-`, a tartományban legalább egy pont); a `?`, `&`, `#`, `%`, szóköz, vessző, pontosvessző, sortörés, megjelenített név és több cím **elutasított** (különben a `mailto:` további paramétert, pl. másolatot nyithatna). A cím a hivatkozásban százalékkódolva szerepel, csak a tárgy külön paraméter.
- Az 5xx hibaoldalon (500 és 503) egy `mailto:` hivatkozás jelenik meg. **500-nál** a tárgyban a hibahivatkozás szerepel (`Hibabejelentés <azonosító>` / `Problem report <id>`, a bérlő nyelvén). **503-nál** (a „hamarosan újra elérhető vagyunk” oldal) hibahivatkozás nincs, a tárgy általános (`Hibabejelentés` / `Problem report`); a 503 kivételeket a rendszer szándékosan nem jelenti és nem azonosítja. A telepítő saját karbantartási oldala (`ft-deploy maintenance on`, nginx) statikus, **azon cím nem jelenik meg**. 4xx oldalon és JSON-válaszban a cím nem jelenik meg.
- Az `ft:preflight` `support-contact` ellenőrzése `WARN`, amíg a cím üres vagy nem egyetlen, egyszerű e-mail-cím; ez tudatos Tulajdonosi döntést kényszerít ki, mielőtt a `--strict` zöld lehetne ([`../operations/preflight.md`](../operations/preflight.md)).
- Beállítás az éles `app.env`-ben: `SUPPORT_EMAIL=contact@vendolum.com`. **A címet csak akkor szabad beállítani, ha a postafiók létezik és figyelt** (D3/D12: a domain levelezése): különben a bérlő egy olvasatlan címre ír. A compose alapértéke üres (rejtett), a beállítás tudatos lépés.

## 3. Mit adjon meg a bejelentő (sablon)

A bérlőnek küldendő, rövid sablon (e-mail törzse):

```
Mi történt (egy-két mondat):
Mit vártál:
Hol (oldal vagy képernyő, kassza: melyik eszköz):
Mikor (dátum, óra):
Hivatkozási azonosító (ha az oldalon láttál ilyet):
Kategória: adatvesztés / számlázási hiba / eladási hiba / kozmetikai / kérés
Képernyőkép (ha van; ne legyen rajta jelszó vagy kulcs):
```

Jelszót, kulcsot, 2FA-kódot vagy kártyaadatot **soha** nem kell és nem szabad megadni.

## 4. Kategóriák és súlyosság (javaslat; a vállalt válaszidő a Tulajdonos jóváhagyására vár, D7)

A terv 25. G pontja négy hibakategóriát nevez meg. A súlyosság és a válaszidő-keret **javaslat**, a Tulajdonos még nem hagyta jóvá:

| Kategória | Példa | Súlyosság | Javasolt kezelés | Javasolt első válasz (munkaidőben) |
|---|---|---|---|---|
| adatvesztés | eltűnt termék, vevő vagy készletmozgás; az import hibásan írt | S1 | az érintett művelet leállítása, az üzemeltető értesítése; a mentésből visszaállítás döntése ([`../operations/backup-restore-runbook.md`](../operations/backup-restore-runbook.md)) | 4 óra |
| számlázási hiba | rossz számla vagy előfizetés-díj, elmaradt kiállítás | S1 | a kiállítás/fizetés leállítása (flag), egyeztetés | 4 óra |
| eladási hiba | a kassza nem tud eladni, nyugta-hiba, offline szinkron-ütközés | S2 | a lehető leghamarabb | 1 munkanap |
| kozmetikai | elírás, elcsúszott felület, fordítási hiba | S3 | a következő kiadási ciklusban javítjuk | 2 munkanap |
| kérés | új funkció, módosítási igény | – | gyűjtjük, a pilot után rangsoroljuk | 2 munkanap |

A „munkaidő” (javaslat: hétköznap 9–17 óra, budapesti idő) és az órák **a Tulajdonos jóváhagyására várnak**; a pilot alatt éjszakai vagy hétvégi készenlét nincs javasolva.

A javaslat a D7 ajánlásából következik (az első három kategória munkaidőben a lehető leghamarabb, a kozmetikai a következő kiadási ciklusban). **A Tulajdonos jóváhagyásáig a bérlőnek konkrét válaszidő nem ígérhető.**

## 5. Feldolgozás (az üzemeltetőnek)

1. **Visszaigazolás:** a bejelentő kap egy rövid választ (kategória, hogy foglalkozunk vele; válaszidő csak, ha a Tulajdonos rögzítette).
2. **Azonosítás:** a hibahivatkozásból a naplóban és a hibafigyelésben ([`../operations/error-reporting.md`](../operations/error-reporting.md)) megkereshető a hiba; a bérlő-azonosító és az időpont a jegyzetbe kerül.
3. **Hibajegy** a privát tárban (kategória, súlyosság, hivatkozás, bérlő, reprodukció, a bérlő adatának minimuma).
4. **Döntés:** javítás kiadással; kikapcsolás flaggel (`ft:flag:disable`); visszalépés (`ft-deploy rollback`); adat-visszaállítás ([`../operations/go-live-runbook.md`](../operations/go-live-runbook.md) 2. pont, visszalépési döntési rend).
5. **Lezárás:** a bejelentő értesül a megoldásról; az S1 hibákról rövid utólagos jegyzet (mi, miért, mi változott) az átadási naplóba.
6. **Heti áttekintés** a pilot alatt: nyitott jegyek kategóriánként, ismétlődő hibák, kérések listája.

Belső hibajegy-sablon:

```
Cím:
Kategória / súlyosság:
Bérlő, bejelentő (a minimum):
Hibahivatkozás:
Mikor, hol:
Reprodukció:
Naplóbejegyzés / hibafigyelés hivatkozása:
Döntés (javítás / flag / visszalépés / visszaállítás):
Állapot, felelős, határidő:
```

## 6. Nincs eldöntve vagy kipróbálva

- A `contact@vendolum.com` postafiók létezése és figyelése (a domain levelezése, D3/D12); a vállalt válaszidő és a munkaidő jóváhagyása (D7); a készenléti szokás.
- A levél kézbesítése a postafiókba: a címet beállítás után **valós levéllel** kell kipróbálni (hibaoldalról indított `mailto:` és közvetlen levél), ez nincs elvégezve.
- A ticket-rendszer (később, D7).
