# Jogosultsági mátrix

A rendszer szerepkörei és a modulok jogosultságai (a terv 4. pontja, 1.3). **Ez a fájl a teszt forrása**: a `modules/Core/tests/Authorization/PermissionMatrixTest` beolvassa a lenti táblázatokat, és minden cellát HTTP-n át ellenőriz (✓: 2xx, –: 403 vagy 404). Ha egy jogosultság vagy alapértelmezett kiosztás változik, ezt a fájlt és a modul `module.json`-ját ugyanabban a PR-ben kell módosítani; különben a teszt elbukik. Hogyan kell jogosultságot felvenni: [`ft-permissions`](../.ai/skills/ft-permissions/SKILL.md).

## Szerepkörök

| Szerepkör | Kulcs | Szint | Megjegyzés |
|---|---|---|---|
| Rendszergazda | – | platform | külön guard (`platform`), nem bérlői szerep, a bérlői jogosultságok rá nem vonatkoznak; a felülete a 2.3-ban jön (`Contracts\Authorization\PlatformAdministration`) |
| Tulajdonos | `owner` | bérlő | minden deklarált jogosultság; kötelező kétlépcsős azonosítás (mindig; más szerepkörökre az env `TWO_FACTOR_REQUIRED_ROLES` terjeszti ki, pl. `owner,manager`); csak tulajdonosátadással adható |
| Vezető | `manager` | bérlő | a modulok `module.json`-ja szerinti alapkiosztás |
| Pénztáros | `cashier` | bérlő | a modulok `module.json`-ja szerinti alapkiosztás (a Core-ban nincs jogosultsága) |
| Könyvelő | `accountant` | bérlő | csak `*.view` és `*.export` jogosultság kaphat; több bérlőben is lehet tag |
| Egyedi szerepkör | a bérlő adja | bérlő | csak abban a bérlőben látszik és érvényes, ahol létrehozták; legfeljebb a létrehozó saját jogosultságai |

Szerep-szabályok (nem jogosultságok, a `TenantRoleManager` és a `RoleAssignmentTest` ellenőrzi):

- Szerepet (meghívóval vagy tagkezeléssel) csak az adhat, akinek a szerep minden jogosultsága megvan; a `owner` szerep meghívóval és tagkezeléssel nem adható.
- Tagot csak az kezelhet, akinek a tag minden jogosultsága megvan; tulajdonost csak tulajdonos.
- Tulajdonost csak tulajdonos nevezhet ki, tulajdonosátadással (`POST /app/members/{id}/ownership`, jelszó-megerősítéssel).
- Tag kétlépcsős azonosítását (elveszett eszköz) az állíthatja vissza, aki a tagot kezelheti (`core.members.manage`, a fenti szabály szerint; jelszó-megerősítéssel, `POST /app/members/{id}/two-factor/reset`); saját magára senki. Mindenki csak a saját 2FA-ját állíthatja be, kapcsolhatja ki és generálhat helyreállító kódot ([`security/two-factor.md`](security/two-factor.md)).
- Az utolsó aktív tulajdonos nem távolítható el és nem fokozható le; saját szerepét senki nem módosíthatja.

## core

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `core.members.view` | ✓ | ✓ | – | – | a bérlő tagjainak és szerepeinek listája |
| `core.members.manage` | ✓ | ✓ | – | – | tag szerepének módosítása, tag eltávolítása (a szerep-szabályok szerint) |
| `core.invitations.manage` | ✓ | ✓ | – | – | meghívók listája, küldése és visszavonása |
| `core.roles.view` | ✓ | ✓ | – | – | a rendszer- és az egyedi szerepkörök listája a jogosultságaikkal |
| `core.roles.manage` | ✓ | – | – | – | egyedi szerepkör létrehozása, módosítása, törlése (létrehozás és módosítás csak a `core.custom-roles` funkciót tartalmazó csomagban: Prémium, Barát) |
| `core.audit.view` | ✓ | – | – | – | a tevékenységnapló (audit) olvasása: ki, mikor, mit tett a bérlőben; IP-cím, eszköz és a payload személyes adata nélkül (a bérlő jelenlegi tagjának neve az aktorként megjelenik); csak a bérlő saját sorai; export nincs |
| `core.privacy.manage` | ✓ | – | – | – | adatalanyi kérelmek felvétele és kezelése: a vevő vagy beszállító adatainak exportja (JSON/CSV), anonimizálása és a kérelem lezárása; a nyilvántartás személyes adat értéket nem tárol; a bérlői adatvédelmi sablonok (vásárlói tájékoztató, 30. cikk nyilvántartás, válaszlevelek) megnyitása és letöltése (S10) |
| `core.settings.view` | ✓ | ✓ | – | ✓ | a bérlő beállításai és a bérlőprofil (név, nyelv, ország, **alapértelmezett ország** (`core.default-country` flag, alapból be), pénznem, kapcsolattartó, időzóna); a Pénztáros nem látja |
| `core.settings.manage` | ✓ | – | – | – | a bérlő beállításainak, **az alapértelmezett ország** (`PATCH /app/settings/default-country`, auditált) és a bérlőprofil (kapcsolattartó, számlaértesítő cím, fizetési alapértékek, időzóna) módosítása; csak a Tulajdonos (a rendszerszerepek közül más nem kapja, a `module.json` `roles` listája ezért üres, a Tulajdonos minden jogosultságot beépítve birtokol) |

A feature flag kezelése (`ft:flag:*`) platform-szintű, ezért nem bérlői jogosultság.

**Egyedi szerepkör módosítása.** A hívó csak olyan szerepkört módosíthat, amelynek *jelenlegi* jogosultságai és *új* jogosultságai is mind a hívó saját jogosultságai közé tartoznak; így a kisebb jogú szerepkör-kezelő nem csupaszíthatja le a nála magasabb jogú tagok szerepkörét (403, `role_not_assignable`).

**Csak olvasható mód (a `billing.enforcement` flag mögött).** A `tenant` middleware a nem biztonságos (nem `GET`/`HEAD`) kéréseket tiltja (403 `billing_read_only`), kivéve ezeket az útvonalcsoportokat: `billing.*`, `core.tenants.*` (bérlőváltás), `core.notifications.*`, `core.tenant-lifecycle.*` (a munkaterület exportja és törlése), `core.privacy-requests.*` (adatalanyi kérelmek teljesítése), `core.tenant-settings.dpa.accept` (adatfeldolgozási megállapodás elfogadása) és `logout`. Indok: a bérlő az adatait akkor is kikérhesse és törölhesse, ha a csomagja lejárt, és a jogszabályi határidős teendők ne akadjanak el. Teszt: `modules/Core/tests/Tenancy/ReadOnlyModeAllowedRoutesTest`.

## catalog

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `catalog.products.view` | ✓ | ✓ | – | – | termék-, változat- és kategórialista megtekintése |
| `catalog.products.manage` | ✓ | ✓ | – | – | termék, termékváltozat és kategória létrehozása, módosítása és törlése |

## customers

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `customers.view` | ✓ | ✓ | – | – | a vevők listájának megtekintése |
| `customers.manage` | ✓ | ✓ | – | – | vevő létrehozása, módosítása és törlése |

A Pénztáros és a Könyvelő a vevők listáját (`/app/customers`) nem látja. A POS vevőkeresője nem ezt a jogot kéri, hanem a `CustomerDirectory::search()` szerződésen át a POS saját jogosultságával fut, és nevet, e-mail-címet, telefonszámot ad vissza; a vevőmodul (`customers`) kikapcsolt csomagnál a keresés üres. A Könyvelő olvasási joga a számlázás/riportok szeletével jön.

## import

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `import.view` | ✓ | ✓ | – | – | az importfuttatások listájának és állapotának megtekintése |
| `import.undo` | ✓ | ✓ | – | – | egy befejezett futás visszavonása a lejárati ablakon belül és a visszavonási jelentés letöltése (a `import.undo` feature flag mellett) |
| `import.run` | ✓ | ✓ | – | – | fájl feltöltése, oszlop-hozzárendelés, előnézet, próbafuttatás, indítás, megszakítás, hibajelentés letöltése és a feltöltött fájl törlése |

Az `import.run` önmagában nem elég: az adott import célja a saját jogosultságát is kéri (vevőimportnál `customers.manage`, termékimportnál `catalog.products.manage`, beszállítóimportnál `purchasing.manage`, induló készletnél és minimum készletnél `inventory.stock.manage`, anyagjegyzék-importnál `manufacturing.boms.manage`), a célmodul pedig csak akkor érhető el, ha a bérlő csomagja tartalmazza (a beszállítóimport az Üzlet csomagtól). Az Import oldalai 404-et adnak, ha egyetlen célpont flagje sincs bekapcsolva (`import.customers`, `import.products`, `import.suppliers`, `import.stock`, `import.stock-thresholds`, `import.boms`); egy célpont flagje kikapcsolva az adott célpontot rejti el.

## pos

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `pos.sales.view` | ✓ | ✓ | ✓ | – | az eladások listájának, részleteinek és a kasszaoldalnak a megtekintése |
| `pos.sales.sell` | ✓ | ✓ | ✓ | – | eladás rögzítése a kasszán |
| `pos.returns.manage` | ✓ | ✓ | ✓ | – | részleges visszárú és teljes sztornó rögzítése |
| `pos.closings.view` | ✓ | ✓ | ✓ | ✓ | napi zárási riportok és mentett zárások megtekintése |
| `pos.closings.manage` | ✓ | ✓ | ✓ | – | napi zárás létrehozása és lezárása |
| `pos.sales.manual-line` | ✓ | ✓ | ✓ | – | kézi tétel (katalógus nélküli sor) felvétele az eladásra |
| `pos.sales.approve-manual-line` | ✓ | ✓ | – | – | kézi tétel felvétele, ha a bérlő a kézi tételt vezetői jóváhagyáshoz kötötte (`pos.manual_line.requires_approval`) |
| `pos.settings.manage` | ✓ | ✓ | – | – | a kassza beállításai (kasszacsilingelés, kézi tétel jóváhagyása) |
| `pos.devices.manage` | ✓ | ✓ | – | – | offline kassza-eszközök párosítása és visszavonása, a szinkron-ütközések elfogadása és elvetése (`pos.offline` flag mögött) |

## cash-management

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `cash-management.view` | ✓ | ✓ | ✓ | – | pénztárak, kasszák és pénzmozgások megtekintése |
| `cash-management.manage` | ✓ | ✓ | ✓ | – | kassza nyitása/zárása és pénzmozgás rögzítése |
| `cash-management.registers.manage` | ✓ | ✓ | – | – | pénztár létrehozása |
| `cash-management.close.approve-difference` | ✓ | ✓ | – | – | a kassza zárása eltéréssel írásos indoklás nélkül; a többi szerepkör eltérésnél csak kötelező indoklással zárhat |

A modul elérése három feltételhez kötött: a `cash-management.sessions` feature flag be van kapcsolva (alapból ki), a bérlő csomagja tartalmazza a `cash-management` modult és funkciót (Üzlet csomagtól), és a felhasználónak megvan a jogosultsága; a feltételeket az útvonalak és a szolgáltatás belépési pontjai is ellenőrzik. A régi `cash.view` és `cash.manage` nevet a Core adatmigrációja az új nevekre másolja az egyedi szerepköröknél (`2026_12_27_100000_grant_cash_management_permissions_to_existing_holders`). Az egyedi szerepkörök a két új jogosultságot nem kapják meg automatikusan (pénztárat csak a Tulajdonos és a Vezető hoz létre, eltérést indoklás nélkül csak ők zárhatnak); a bérlő igény szerint kioszthatja.

## invoicing

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `invoicing.invoices.view` | ✓ | ✓ | – | ✓ | számlák listájának és adatainak megtekintése |
| `invoicing.invoices.manage` | ✓ | ✓ | – | – | piszkozat-számla létrehozása, módosítása és törlése |
| `invoicing.invoices.issue` | ✓ | ✓ | – | – | számla kiállítása, egyeztetése (`reconcile`), módosító és sztornó bizonylat; a privát API `invoices:issue` hatóköre is ezt kéri |
| `invoicing.invoices.send` | ✓ | ✓ | – | – | a kiállított számla e-mailben küldése és újraküldése (`POST /app/invoicing/{invoice}/deliveries`, `.../deliveries/{delivery}/resend`; OI15, a `invoicing.delivery-email` flag mögött); a kézbesítési előzményt (`GET .../deliveries`) a `invoicing.invoices.view` jogosultság olvashatja |
| `invoicing.tax-reporting.view` | ✓ | ✓ | – | ✓ | az adóhatósági beküldés állapota, a hatósági üzenetek és az ellenőrzési export (a felület a saját számlázóval jön) |
| `invoicing.own.manage` | ✓ | – | – | – | a saját számlázó aktiválása, számlatömb és arculat (a felület az OI1–OI5 szeletekkel jön; megerősített jelszóval) |
| `invoicing.nav-credentials.manage` | ✓ | – | – | – | a NAV technikai felhasználó kulcsainak mentése, igazolása, cseréje és visszavonása (OI7; megerősített jelszóval és kétfaktoros belépéssel); az `invoicing.own.manage` ehhez nem elég |
| `invoicing.incoming-invoices.view` | ✓ | ✓ | – | ✓ | a NAV-ból letöltött, a bérlőnek kiállított (bejövő) számlák listája, részletei és a szinkron állapota (OI21a; az `invoicing-hu.incoming-invoices` flag mögött) |
| `invoicing.incoming-invoices.sync` | ✓ | ✓ | – | – | a bejövő számlák letöltésének kézi indítása (OI21a; az ütemezett szinkron jogosultságtól független, bérlői flaghez és csomaghoz kötött) |

A `invoicing.invoices.issue` és `.send` jogot a `2026_12_26_110000_grant_invoice_issue_and_send_to_custom_roles` adatmigráció minden egyedi szerepkörnek megadja, amelyik ma `invoicing.invoices.manage` jogot tart, így aki a szétválasztás előtt kiállíthatott, utána is kiállíthat; a rendszerszerepkörök (Tulajdonos, Vezető) a modul `module.json` fájlja szerint kapják.

A ReceiptData modul (NAV eNyugta napi adatszolgáltatás) nem vezet be saját jogot: az útvonalai, a szolgáltatása és a beküldést kérő hívásai az `invoicing.invoices.manage` jogot kérik, a `receipt-data` modul-jogosultság (entitlement) és a `receipt-data.enyugta` feature flag mellett, magyar bérlőre. A CLI-parancsok (`ft:receipt-data:*`) rendszerhívások, ezeknek felhasználójuk nincs; a pilot-bérlőknek a modult bérlőnként kell bekapcsolni.

## manufacturing

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `manufacturing.boms.view` | ✓ | ✓ | – | – | anyagjegyzékek és verziók olvasása |
| `manufacturing.boms.manage` | ✓ | ✓ | – | – | anyagjegyzék létrehozása, szerkesztése, aktiválása, archiválása |
| `manufacturing.orders.view` | ✓ | ✓ | – | ✓ | a modul áttekintője és súgója, rendelések, készrejelentések, hiánylista, riportok olvasása |
| `manufacturing.orders.manage` | ✓ | ✓ | – | – | rendelés létrehozása, kiadása, megszakítása, lezárása; visszavonás; egyszerű összeszerelés |
| `manufacturing.orders.complete` | ✓ | ✓ | – | – | készrejelentés rögzítése kiadott rendelésre |
| `manufacturing.costs.view` | ✓ | ✓ | – | ✓ | költség- és önköltségadatok megjelenítése és exportja |
| `manufacturing.settings.manage` | ✓ | – | – | – | gyártási mód, alapértelmezett telephely, túlgyártási tűrés |

## channels

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `channels.connections.view` | ✓ | ✓ | – | – | kapcsolatok és állapotuk megtekintése (titok nélkül), a modul áttekintője és súgója |
| `channels.connections.manage` | ✓ | – | – | – | kapcsolat létrehozása, párosítás, újrapárosítás, visszavonás, titokrotáció, élesítés (`shadow` → `live`) |
| `channels.settings.manage` | ✓ | ✓ | – | – | telephelyek, biztonsági tartalék, igazságforrás, importálandó állapotok, szüneteltetés |
| `channels.links.manage` | ✓ | ✓ | – | – | termék-összerendelés, kizárás, varázsló |
| `channels.sync.view` | ✓ | ✓ | – | – | szinkron-monitor, futások, hibasor |
| `channels.sync.manage` | ✓ | ✓ | – | – | újrapróbálás, kézi szinkron és egyeztetés indítása |
| `channels.orders.view` | ✓ | ✓ | – | ✓ | webshop-rendelések megtekintése és exportja |
| `channels.orders.approve` | ✓ | ✓ | – | – | webshop-rendelések jóváhagyása és elutasítása |
| `channels.orders.documents` | ✓ | ✓ | – | – | jóváhagyott webshop-rendelés vevőjének összekötése a vevőtörzzsel és számlapiszkozat készítése |

## ai

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `ai.assistant.use` | ✓ | ✓ | – | – | a beépített asszisztens használata; az eszközök a saját jogosultságukat külön kérik. A terv (`design.md` 10.9) a Könyvelőnek is megadná, de a Core csak `*.view` és `*.export` jogosultságot enged a Könyvelőnek (`SystemRole::allowsPermission`): Architekt-döntés kell, mielőtt a Könyvelő megkapja |
| `ai.tokens.manage` | ✓ | ✓ | – | – | saját MCP-token létrehozása és visszavonása (az MCP-belépő a C23 szeletben jön) |
| `ai.actions.approve` | ✓ | ✓ | – | – | műveletjavaslat jóváhagyása és elutasítása, a művelet saját jogosultsága mellett (a C24 óta használatban: `/app/ai/actions`, `propose_stock_adjustment`) |
| `ai.usage.view` | ✓ | – | – | – | az AI használatának, költségének és az eszközhívás-naplónak a megtekintése |
| `ai.settings.manage` | ✓ | – | – | – | a bérlőn engedélyezett hatókörök és eszközök, más felhasználók tokenjeinek visszavonása |

## purchasing

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `purchasing.view` | ✓ | ✓ | – | – | a beszállítók, az áruátvételek és (a `purchasing.orders` flag mögött) a beszerzési rendelések listájának megtekintése |
| `purchasing.manage` | ✓ | ✓ | – | – | beszállító létrehozása, módosítása, törlése, áruátvétel rögzítése és (a `purchasing.orders` flag mögött) beszerzési rendelés létrehozása, módosítása, megrendelése és lemondása |
| `purchasing.orders.close` | ✓ | ✓ | – | – | (a `purchasing.orders` flag mögött) részben beérkezett beszerzési rendelés lezárása hiánnyal, kötelező indoklással |
| `purchasing.receipts.reverse` | ✓ | ✓ | – | – | áruátvétel sztornózása kötelező indoklással: a készlet visszavételre kerül, az átvétel nem számít többé a riportban és az utolsó árban |

A Purchasing útvonalai a jogosultságon felül csomag-kapu mögött vannak: `entitlement:purchasing` (modul), a rendeléseknél `entitlement:purchasing,purchasing.orders` (modul és csomag-funkció); csomag nélküli vagy Start csomagú bérlőnek 403, az Üzlet csomagtól elérhető.

## reports

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `reports.view` | ✓ | ✓ | – | ✓ | az eladási, beszerzési, számlázási és készletriportok megtekintése. **Pénzügyi betekintést ad**: a forrásmodulok (POS, Purchasing, Invoicing, Inventory) megtekintési joga nélkül is kiadja a beszerzési árakat, a beszállítóneveket, a számlaösszegeket és a teljes készletet; egyedi szerepkörnél ezt tudatosan kell megadni (a Könyvelő a mátrix szerint így lát) |
| `reports.export` | ✓ | ✓ | – | ✓ | a riportok CSV-exportja |

## inventory

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `inventory.locations.view` | ✓ | ✓ | – | – | a telephelyek listája |
| `inventory.locations.manage` | ✓ | ✓ | – | – | telephely létrehozása, módosítása és törlése |
| `inventory.stock.view` | ✓ | ✓ | – | – | készletszintek és készletmozgások megtekintése |
| `inventory.stock.manage` | ✓ | ✓ | – | – | készletmozgás és korrekció rögzítése |

## billing

| Jogosultság | Tulajdonos (owner) | Vezető (manager) | Pénztáros (cashier) | Könyvelő (accountant) | Mit enged |
|---|---|---|---|---|---|
| `billing.subscription.view` | ✓ | ✓ | – | – | a munkaterület előfizetésének (csomag, állapot, lejárat) megtekintése |
| `billing.subscription.manage` | ✓ | – | – | – | kuponkód beváltása és az előfizetés kezelése (csak a Tulajdonos) |
