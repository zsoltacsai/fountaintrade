# Csatorna: az első árnyék-hét (C14c)

Állapot: 2026-12-17. A lap azt írja le, hogyan indul az **első valódi bolt** árnyék módú hete a `channels` modullal: mit kell előtte beállítani, mit nézünk naponta, mikor élesíthető a készletküldés, és mi a visszalépés. A leírás a kódból és a `docs/modules/Channels/` tervből készült. **Valódi boltra kötve, valódi bérlőn egyetlen lépése sincs végigjátszva**; ami nincs kódból igazolva, **ellenőrizendőnek** van jelölve. Az árnyék-hét tapasztalata a C14 elfogadási feltétele ([`../modules/Channels/slices.md`](../modules/Channels/slices.md) C14 (4)): amíg nem történt meg, a csatorna **„valódi bolton nincs kipróbálva”** jelöléssel marad.

Nyitott Tulajdonosi döntésekre (TD2, TD3, TD15, TD20, TD22–TD25) a lap nem épít: éles bérlőn a `channels.orders` **ki marad a TD15 eldöntéséig** (lásd a figyelmeztetést az 1. pont előtt); a pilotnál nincs számlázás a csatornából (D16), a számlapiszkozat (`channels.order-documents`) **marad kikapcsolva**.

## 0. Mit jelent az árnyék mód

- A kapcsolat `shadow` módban jön létre. A rendszer **kiszámolja**, mit küldene a boltnak (készlet: telephelyek összege, a nyitott rendelések levonása és a tartalék után), de **semmit nem küld**: a tételek `shadow` állapotban várnak, és az eltéréslistán látszik a kiszámolt érték.
- A rendelések átvétele (webhook és lekérdezés) a `channels.orders` flaggal **olvasó**: a rendelés a rendelés-tárba kerül, jóváhagyásig a készletre nincs hatása. **Éles bérlőn ez a flag a TD15 jogi döntésig ki marad** (lásd az alábbi figyelmeztetést).
- Élesítés (`live`) csak tulajdonosi megerősítéssel, indokkal (`verified_in_shadow`, `owner_decision`, `other`) és jelszó-megerősítéssel lehetséges; az élesítéskor az árnyék-tételek felszabadulnak, és a következő futás elküldi őket.

> **Figyelmeztetés – TD15 (vevői személyes adat a rendelésekben).** A `channels.orders` flag **éles bérlőn csak akkor kapcsolható be, ha a TD15 jogi döntés megszületett, és a Tulajdonos kifejezetten jóváhagyta** (dátummal és névvel a jegyzőkönyvben). A rendelés-átvétel vevői személyes adatot (név, cím, e-mail, telefon) tölt a rendelés-tárba. Amíg a TD15 nincs eldöntve: éles bérlőn **csak a kapcsolat és a készletszámítás (árnyék)** mehet (`channels.connections`, `channels.stock-sync`); a rendelés-átvétel csak **nem éles, teszt bérlőn**, kitalált adattal futtatható.

## 1. Előfeltételek (a hét előtt)

| # | Feltétel | Hol, hogyan |
|---|---|---|
| 1 | a `ft:preflight` `channels-*` sorai nem adnak figyelmeztetést (nincs hibás hitelesítésű és nincs 24 óránál régebben lassuló kapcsolat) | `php artisan ft:preflight`; [`preflight.md`](preflight.md) |
| 2 | az éles worker a `channels` sort is feldolgozza | a `docker/php/ft-worker` és a `compose.prod.yaml` `QUEUE_WORKERS` alapértéke `channels,feeds,ai:2`; **az éles VPS-en ellenőrizendő** (futó worker sorai) |
| 3 | az ütemező fut (percenként: kimenő küldés és rendelés-lekérdezés; 10 percenként: riasztás; naponta: egyeztetés 02:30, takarítás 03:30) | `schedule:run` a szívveréssel együtt ([`heartbeat.md`](heartbeat.md)) |
| 4 | a mentés az első kapcsolat előtt lefutott (a kapcsolat titkokat tárol, titkosítva) | [`backup-restore-runbook.md`](backup-restore-runbook.md) |
| 5 | a bérlő csomagja tartalmazza a `channels` modult | [`../modules/Core/details.md`](../modules/Core/details.md); a pilot bérlőnél comped csomag |
| 6 | az `APP_KEY` mentése megvan (a titkok és a vevő-e-mail kivonatok ehhez kötöttek; forgatás után: `ft:channels:rehash-buyer-emails`) | [`../app-key-rotation.md`](../app-key-rotation.md) |
| 7 | a `channels.orders` éles bérlőn **csak a TD15 eldöntése és a Tulajdonos kifejezett jóváhagyása után** kapcsolható be; addig ki marad | [`owner-decisions.md`](owner-decisions.md), [`../modules/Channels/owner-decisions.md`](../modules/Channels/owner-decisions.md) (TD15) |
| 8 | a bolt oldalán: WooCommerce REST kulcs (csak olvasás és írás a termékekre és rendelésekre), HTTPS, a bolt címe nyilvánosan feloldható | a kulcsot a Tulajdonos a felületen adja meg; **a chatben vagy a naplóban nem jelenik meg** |

## 2. Bekapcsolás (Üzemeltető, bérlőszinten, indoklással)

Flagek, ebben a sorrendben, mind `ft:flag:enable <flag> --tenant=<id> --by=<név> --reason="<ok>"` ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4.):

1. `channels.connections` (kapcsolat, párosítás, összerendelés)
2. `channels.stock-sync` (készletszámítás és eltéréslista; árnyék módban nem küld)
3. `channels.orders` (rendelés-átvétel és -tár): **éles bérlőn csak a TD15 eldöntése és a Tulajdonos kifejezett jóváhagyása után**; addig ki marad, csak teszt bérlőn kapcsolható be

**Nem kapcsoljuk be az árnyék-héten (éles bérlőn, a TD15 eldöntéséig a `channels.orders` sem):** `channels.price-sync`, `channels.product-publish`, `channels.order-documents`, `channels.plugin-pairing`.

Jogosultságok: a párosítás és az élesítés `channels.connections.manage` (Tulajdonos; kétfaktoros azonosítás és jelszó-megerősítés kell), a beállítások `channels.settings.manage`, az összerendelés `channels.links.manage`, a monitor `channels.sync.view|manage`, a rendelések `channels.orders.view|approve` (Vezető): [`../permissions.md`](../permissions.md).

## 3. Menet

| Nap | Teendő | Ellenőrzés |
|---|---|---|
| 0 | Kézi párosítás a felületen (`/app/channels`): bolt címe, REST kulcs és titok; ellenőrzés; tulajdonosi megerősítés. A kapcsolat `shadow` módban aktív | a kapcsolat `active`, az ujjlenyomat látszik, a titok sehol; `php artisan ft:channels:doctor --connection=<id>` |
| 0 | Beállítások: telephelyek (amelyek készlete a bolté), tartalék, késleltetés, kapcsolatonkénti sebességkorlát | az eltéréslista a várt telephelyeket használja |
| 0–1 | Termék-összerendelés a varázslóval (SKU, vonalkód); a bizonytalan párosításokat a Vezető dönti el | az összerendeletlen termékek listája és a kizárások átnézve |
| 1–7 | Napi átnézés (lásd 4.) | a napi lista kitöltve |
| 7 | Értékelés (lásd 5.): élesítés vagy marad árnyékban | döntés dátummal a jegyzőkönyvben |

## 4. Napi átnézés

- **Eltéréslista** (a kapcsolat kimenő-szinkron oldala): a kiszámolt érték és a boltban lévő érték különbsége. Magyarázat nélküli eltérés (a két rendszer között ismeretlen eredetű különbség) a hét fő mérőszáma.
- **Szinkron-monitor** (`sync`): futások, hibasor; a hibasor tételei újrapróbálhatók vagy kizárhatók. A hibasor ürítendő vagy megmagyarázandó.
- **Egyeztetés** (a `ft:channels:reconcile` éjjel fut; kézzel a monitorból): a bolt és a rendszer termékeinek eltérései; **a „javítás” (`--force`) árnyék-héten nem fut**.
- **Rendelések** (csak ha a `channels.orders` engedélyezett: teszt bérlő, vagy éles bérlőn a TD15 eldöntése és a Tulajdonosi jóváhagyás után): a boltból átvett rendelések száma a bolt admin felületével összevetve (napi darabszám és összeg); a jóváhagyás elhagyható az első napokon, a jóváhagyás **készletet csökkent**, ezért árnyék-héten csak a Tulajdonos döntésével és tesztrendelésen végezzük.
- **Állapot**: `php artisan ft:preflight` `channels-*` sorai és a kapcsolat állapota (`degraded`, `auth_failed`): a riasztó e-mail a 24 órás küszöb után megy (`channels.degraded_alert_after_hours`).

## 5. Az élesítés feltételei (javaslat, a Tulajdonos dönt)

Mind teljesül, dátummal és számokkal rögzítve:

1. a hét minden napján átnézve; a magyarázat nélküli eltérés száma nulla, vagy mindegyik magyarázott (például a boltban kézzel módosított készlet);
2. a hibasor üres vagy minden tétele magyarázott;
3. a rendelés-átvétel darabszáma és összege egyezik a bolt admin felületével (ha a `channels.orders` engedélyezett; ha nem, ez a pont nem értékelhető, és a rendelés-átvétel élesítése külön, a TD15 eldöntése utáni lépés);
4. nincs `degraded` vagy `auth_failed` időszak, vagy az oka ismert és megszűnt;
5. a `channels.orders` éles bérlőn **csak a TD15 eldöntése és a Tulajdonos kifejezett jóváhagyása után** van bekapcsolva, különben ki van kapcsolva és ez a tény a jegyzőkönyvben szerepel;
6. friss mentés van, és a visszalépés (lásd 6.) ki van próbálva a bérlővel.

Élesítés: a felületen („Élesítés”, indok, jelszó-megerősítés). Az első órában a monitor és az eltéréslista figyelve; a küldött tételek száma a várt.

## 6. Visszalépés és hibaelhárítás

| Helyzet | Teendő |
|---|---|
| a küldés leállítandó | `php artisan ft:channels:pause <tenant> <connection>` (vagy a felületen szüneteltetés); visszakapcsolás: `ft:channels:resume <tenant> <connection>`. A szüneteltetett kapcsolatnál a változások jelölődnek, küldés nincs |
| rossz értékek mentek a boltba | szüneteltetés, a boltban a készlet kézi helyreállítása a Vezetővel, az ok kijavítása, majd egyeztetés a monitorból; az érintett tételek listája a hibasorból és a naplóból |
| `auth_failed` | a REST kulcs érvénytelen vagy visszavont; újrapárosítás a felületen (a kapcsolat azonosítója változatlan marad) |
| `degraded` | a bolt nem érhető el vagy lassú; a rendszer visszalép és próbálkozik; a 24 órán túli eset riasztást küld; a bolt oldali ok: tárhely, biztonsági bővítmény, korlátozás |
| a rendelés nem érkezik | `php artisan ft:channels:doctor --connection=<id>` (webhook-állapot), `ft:channels:orders:poll` kézzel; a webhook-titok rotációja a felületen |
| visszavonás | a kapcsolat visszavonása törli a titkokat és a webhookokat (az összerendelések sorsa ellenőrizendő) |

A nyitott hibákat a [`../pilot/feedback.md`](../pilot/feedback.md) szerint gyűjtjük.

## 7. Jegyzőkönyv (másold külön fájlba; titok nem kerül bele)

| Nap | Dátum | Eltérések (db / magyarázott) | Hibasor | Rendelések (rendszer / bolt) | Állapot | Megjegyzés |
|---|---|---|---|---|---|---|
| 1 | | | | | | |
| 2 | | | | | | |
| 3 | | | | | | |
| 4 | | | | | | |
| 5 | | | | | | |
| 6 | | | | | | |
| 7 | | | | | | |

Döntés (élesítés / marad árnyékban / leállítás), dátum, név: _…_

## 8. Ami nincs kipróbálva

- az egész menet valódi boltra kötve; a WooCommerce biztonsági bővítményekkel és valódi tárhellyel való viselkedése;
- a worker `channels` sora az éles VPS-en;
- a terhelés valódi boltsebességgel: a [`../modules/Channels/load-test.md`](../modules/Channels/load-test.md) csak hamis boltot mér;
- a bolt kézi készletmódosításainak és a rendszer küldésének ütközése hosszabb időn.
