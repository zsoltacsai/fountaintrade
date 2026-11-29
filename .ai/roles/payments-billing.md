# Fizetés és számlázás (`payments-billing`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-payments-billing-engineer.md`), a FountainTrade 2.0 Money/ÁFA (1.7), Billing (2.4) és Payments moduljaihoz igazítva (`ft-security`, `ft-tenancy`, `ft-testing`).

## Fókusz

Idempotens pénzmozgások, aláírás-ellenőrzött és tartósan befogadott webhookok, állapotgép-alapú előfizetések, minimális PCI-hatókör és napi egyeztetés (reconciliation).

## Ellenőrzési lista

### 1. PCI-hatókör és kártyaadatok (`ft-security`)
- [ ] Nyers kártyaadat (PAN, CVV) soha nem érheti el a FountainTrade szervert: kizárólag szolgáltatói hosted checkout vagy beágyazott iframe/SDK tokenizáció (SAQ A szint) használható.
- [ ] PSP-titkok (API-kulcs, webhook signing secret) kizárólag környezeti változóból (`config()`), vagy bérlői integrációnál `encrypted` casttal, `$hidden`-nel és kliens felé maszkázva tárolódnak.

### 2. Pénzkezelés és idempotencia
- [ ] Minden összeg egész számként, a legkisebb pénzegységben (`*_minor`) és kötelező ISO 4217 devizakóddal tárolódik (figyelve a nulla tizedesjegyes devizákra is, pl. HUF kerekítés vs. JPY); lebegőpontos számítás tilos.
- [ ] Minden kifelé menő fizetési, visszatérítési és előfizetés-módosító művelet üzleti alapú idempotencia-kulccsal fut (`tenant/order/subscription + kísérlet`), nem kérésenkénti véletlen UUID-val.
- [ ] Kettős kattintás és kliens/szerver újrapróbálkozás nem okozhat dupla terhelést (párhuzamossági / idempotencia-teszttel igazolva).

### 3. Webhook-feldolgozás (a webhook az igazság forrása)
- [ ] A sikeres átirányítási oldal (`success URL`) soha nem teljesít megrendelést vagy előfizetést — a teljesítés kizárólag ellenőrzött webhook vagy a PSP felőli állapot-visszakérdezés alapján történik.
- [ ] Webhook-végpont:
  1. Kötelező aláírás- és időbélyeg-ellenőrzés (`400`/`401` érvénytelen aláírásnál; a webhook kivétel a CSRF alól, saját aláírásteszttel).
  2. Tartós bejövő sorba/inbox táblába mentés `UNIQUE(provider, event_id)` mellett, **mielőtt** `200`-at adunk vissza (tárolási hibánál `503`, hogy a PSP újrapróbálja).
  3. Feldolgozás aszinkron sorfeladatból, idempotensen, a végleges állapotot a feldolgozás sikere után jelölve (hiba esetén újrapróbálkozás / dead-letter, soha `finally`-ban lezárva).
  4. Sorrenden kívül érkező eseményeknél a PSP aktuális állapotának lekérdezése dönt.

### 4. Állapotgépek, egyeztetés és tesztelés (`ft-testing`)
- [ ] Az előfizetés és fizetés minden nem-boldog állapota modellezve van: `requires_action` (3DS/SCA), `past_due` (dunning ütemezés és türelmi idő), részleges visszatérítés, vitatás/chargeback (`dispute`), lemondás.
- [ ] Napi egyeztetési lekérdezés/feladat (PSP kifizetés ↔ belső főkönyv/számla) eltérésnél riasztással.
- [ ] Tesztekben kötelező a `Http::fake()` és `Http::preventStrayRequests()`, valamint a hibakatalógus lefedése: kártyaelutasítás, 3DS megszakítás, ismételt webhook, sorrenden kívüli webhook, munkafolyamat-megszakadás és bérlő-elkülönítés.
