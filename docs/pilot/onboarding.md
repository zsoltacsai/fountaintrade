# Pilot bérlő bevezetése: lépésről lépésre

Állapot: 2026-12-12. A lap azt írja le, **ki, mit, milyen sorrendben** csinál egy új (pilot) bérlőnél, a fiók létrehozásától az első éles napig. A leírás a kódból és a modul-dokumentációból készült; **valódi bérlőn, valódi éles környezetben egyetlen lépése sincs végigjátszva**, ezért a lépések „Ellenőrzés” oszlopa egyben a végigjátszás jegyzőkönyvének váza. Ami nincs kódból igazolva, **ellenőrizendőnek** van jelölve. A pilot-feltételek (D10, D16, D17) és a pilot bérlő kijelölése a Tulajdonos döntése: [`../operations/owner-decisions.md`](../operations/owner-decisions.md).

**Szereplők.** *Üzemeltető*: a platform üzemeltetője (platform-admin, `/admin`, kötelező 2FA). *Tulajdonos*: a bérlő `owner` szerepű felhasználója. *Vezető*, *Pénztáros*, *Könyvelő*: a bérlő további tagjai ([`../permissions.md`](../permissions.md)).

## 0. Előfeltételek (az első bérlő előtt, egyszer)

| Feltétel | Hol |
|---|---|
| a `ft:preflight --strict` zöld az éles konfiguráción, a tudatos `WARN`-ok dátumozva, névvel dokumentálva | [`../operations/preflight.md`](../operations/preflight.md), [`../operations/go-live-checklist.md`](../operations/go-live-checklist.md) 7. pont |
| a levélküldés működik (a regisztráció **megerősített e-mail nélkül nem enged be az `/app`-ba**, ezért az SMTP/Resend nélkül a bérlő nem tud regisztrálni) | [`../operations/email.md`](../operations/email.md) |
| a `core.invitations` (és a `core.members`, `core.tenant-settings`) flag a böngészős végigkattintás után platformszinten be van kapcsolva | [`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4.1 |
| a mentés fut, az `ft-backup full` lefutott az első bérlői adat előtt | [`../backup.md`](../backup.md) |
| a támogatási elérhetőség és a hibabejelentés rendje megvan (a bérlő tudja, hová írjon) | `feedback.md` (ha a PR beolvadt), addig [`troubleshooting.md`](troubleshooting.md) 0. pont |

## 1. A menet

| # | Lépés | Ki | Hol / parancs | Ellenőrzés |
|---|---|---|---|---|
| 1 | **Fiók és bérlő létrehozása.** Az ügyfél a nyilvános oldalon regisztrál: ország, céges adatok (magyar adószám, bankszámla), ÁSZF és adatvédelmi elfogadás. A magyar adószámnál a NAV-lekérdezés kitölti az adatokat, ha a technikai felhasználó be van állítva (különben a kézi kitöltés mindig működik). Egy tranzakcióban jön létre a felhasználó, a bérlő, a bérlői profil, az aktív tagság és az `owner` szerep | Tulajdonos (vagy az Üzemeltető az ügyféllel együtt) | `/register` | a regisztráció után a bérlő automatikusan ki van választva; a Tulajdonos üdvözlő értesítést kap (`TenantCreated`) |
| 2 | **E-mail megerősítése.** Fortify: az `/app` megerősített e-mail nélkül nem érhető el | Tulajdonos | a levélben kapott hivatkozás | a belépés az `/app`-ba sikerül. Ha nem érkezik levél: [`troubleshooting.md`](troubleshooting.md) 1. |
| 3 | **Kétlépcsős azonosítás (2FA).** A Tulajdonosnak mindig kötelező; ha nincs bekapcsolva, a rendszer a fiók biztonsági oldalára irányít (`/app/settings/security`) | Tulajdonos | QR-kód a hitelesítő alkalmazásba, **helyreállítási kódok elmentése** | a következő belépés kéri a kódot; a helyreállítási kódok a Tulajdonos jelszókezelőjében vannak ([`troubleshooting.md`](troubleshooting.md) 2.) |
| 4 | **Csomag hozzárendelése.** Az önállóan regisztrált bérlőnek ma **nincs csomagja** (az egyedi szerepkör szerkesztője és a csomaghoz kötött modulok zártak, amíg nincs). A pilotnál a csomag kézi (comped) hozzárendelés (a „Barát” csomag rejtett; a modulokat és a kiegészítőket a csomagdefiníció adja). Két út: (a) az Üzemeltető a bérlőnek **comped** csomagot ad; (b) a Tulajdonos beváltja az Üzemeltetőtől kapott **Barát kódot** | Üzemeltető, illetve Tulajdonos | (a) `/admin/billing` → bérlő részlete → comped hozzárendelés (indoklás kötelező, 3–500 karakter; `billing.subscriptions` flag); (b) kód beváltása (`POST /app/billing/redeem`, a felületi űrlap helye **ellenőrizendő**; `billing.coupons` flag, a „Barát regisztráció engedélyezve” platform-kapcsoló bekapcsolva: `/admin/billing/coupons`) | a `/app/billing` az áttekintőn a csomagot és a lejáratot mutatja; a menüben megjelennek a csomag moduljai. A Barát / comped munkaterület nem ajánlhat és nem kap korai-ügyfél árzárat, amíg nem fizet |
| 5 | **A bérlői flagek.** A modul-funkciók flag mögött vannak, alapból **ki**. A pilot bérlőnek szükséges flagek bekapcsolása **bérlőszinten**, a Tulajdonos döntésével | Üzemeltető | `php artisan ft:flag:enable <flag> --tenant=<id> --by=<név> --reason="<ok>"` ([`../pilot-install-checklist.md`](../pilot-install-checklist.md) 4.) | `ft:flag:list`; minden változás naplóbejegyzést ad. A pilot által használt flagek listája a Tulajdonos döntése (például `import.customers`, `import.suppliers`, `import.products`, `import.stock`, `import.undo`, `pos.offline`; **a pontos lista bérlőnként rögzítendő**) |
| 6 | **Cégadatok és beállítások.** A bérlői profil (név, nyelv, ország, pénznem, kapcsolattartó, számlaértesítő cím, fizetési alapértékek, időzóna) | Tulajdonos | `/app/settings/tenant` (bérlői beállítások; `core.settings.manage`) | a profil adatai a számlán és a levelekben megjelennek |
| 7 | **Számlázó és NAV.** A pilot **számlakiállítás nélkül indul** (D16): a számlákat a szolgáltató saját felülete adja, a `billing.checkout` flag ki, `BILLING_MODE=test`. Az élő számlakiállítás külön döntés és külön kapu ([`../operations/go-live-checklist.md`](../operations/go-live-checklist.md) 6. pont) | Üzemeltető, Tulajdonos | – | a számlázó-beállítás a felületen üres, a flag ki; **nem állítjuk, hogy a számlakiállítás működik** |
| 8 | **Szerepkörök és meghívók.** A Tulajdonos meghívja a Vezetőt, a Pénztárosokat, a Könyvelőt (az `owner` szerep meghívóval nem adható). Egyedi szerepkör csak Prémium vagy Barát csomagnál | Tulajdonos, Vezető | `/app/invitations` (`core.invitations.manage`) | a meghívó levél megérkezik, az elfogadás után a tag a megadott szerepkörrel van a listán ([`troubleshooting.md`](troubleshooting.md) 1.) |
| 9 | **Törzsadat betöltése** az Import modullal, a [`import-switchover.md`](import-switchover.md) sorrendjében: beszállítók → termékek → induló készlet → vevők | Vezető (Tulajdonos) | `/app/import`, az áttekintő: `/app/import/migration` | az átállási jelentés (CSV) mentve, a hibás sorok kezelve |
| 10 | **Kassza.** Online: a kassza beállításai és az első nyitás; offline (a `pos.offline` flag bérlőnként): eszköz felvétele, 15 perces párosítókód az eszközön, a 12 órás szabály betanítása | Vezető | `/app/pos`, eszközök: `/app/pos/devices` | egy próbaeladás és annak visszárúja/sztornója; offline eszköznél egy szinkron, a függő sor üres. Az offline kassza szabályai: [`troubleshooting.md`](troubleshooting.md) 4. |
| 11 | **Próbanap.** A bérlő a régi rendszer mellett, valódi eladás nélkül végigmegy egy teljes napon: eladás, visszárú, napi zárás, készletellenőrzés | Vezető, Pénztáros | – | a napi zárás összege egyezik a kézi számolással; **a régi rendszer a paritásig marad** (a terv 25. F és 26. pontja) |
| 12 | **Átállási döntés („éles nap”).** Csak a próbanap és az Import jelentés rendben léte után, a Tulajdonos és az Üzemeltető közös döntésével; időpontja és a visszalépés feltétele dátummal rögzítve (D10) | Tulajdonos, Üzemeltető | – | a döntés a jegyzőkönyvben; **a pilot-bérlő kijelölése és az időpont a Tulajdonosnál van, ebben a lapban nincs eldöntve** |
| 13 | **Az első hét.** Naponta rövid egyeztetés, a hibák a [`troubleshooting.md`](troubleshooting.md) szerint; a heti átnézés a [`../operations/routine.md`](../operations/routine.md) szerint | Üzemeltető | – | nyitott hibák listája, adatvesztés nincs |

## 2. Visszalépés a bérlőnél

- **Import:** a futás visszavonható (`import.undo` flag, a futástól számított 14 napon belül; [`import-switchover.md`](import-switchover.md) 6.).
- **Csomag:** a comped hozzárendelés az Üzemeltető által lemondható (`/admin/billing`); a lemondás a csomagot önmagában nem szűkíti azonnal (`canceled`: az entitlement változatlan), a lejárt próba, comped és türelmi idő pedig `suspended` állapotot és csak olvasható módot ad: a pontos viselkedés [`../modules/Billing/details.md`](../modules/Billing/details.md) (az élő viselkedés **ellenőrizendő**).
- **Bérlő törlése:** a törlés a Core adatkezelési folyamata ([`../data-retention.md`](../data-retention.md)); **a pilot adata a pilot után is megmarad (D10)**, ezért törlést csak a Tulajdonos kérésére és külön jegyzőkönyvvel végzünk.

## 3. Ami ebben a lapban nincs

- A **pilot bérlő kiléte, az átállás időpontja és a felelős** (D10): Tulajdonos-döntés.
- **Nyitó számlák és ügyfélegyenlegek**: nincs célmodell, ezért nem importálható; ezt az ügyfélnek előre jelezni kell ([`import-switchover.md`](import-switchover.md) 7.).
- A **jogi szövegek** (ÁSZF, adatkezelés, DPA) tervezetek, amíg a jogi átnézés (D5) nincs meg: a nyilvános szövegeken a tervezet-sáv látszik.
