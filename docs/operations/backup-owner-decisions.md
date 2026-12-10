# Mentés és visszaállítás: Owner-döntések

Állapot: 2026-12-09. Ezeket a döntéseket a Tulajdonos hozza; az ügynök nem találja ki őket. Minden pontnál: a kérdés, a lehetőségek, **javaslat** és mi kell a döntéshez. A szolgáltatói tulajdonságok (díj, régió, objektumzár) szolgáltatói állítások, **nincsenek kipróbálva és a döntés előtt a szolgáltató aktuális dokumentációjában ellenőrizendők**. Hézagelemzés: [`backup-gap-analysis.md`](backup-gap-analysis.md).

## D1. Hová kerül a külső mentés

A feltétel (`backup.md` 3. pont): más szolgáltató vagy legalább más fiók, mint az alkalmazás S3-ja; a kulcspár csak erre a bucketre szól; EU-régió (GDPR).

| Lehetőség | Mellette | Ellene |
|---|---|---|
| **Backblaze B2** (S3-kompatibilis) | az `ft-backup` változtatás nélkül használja (csak konfiguráció); objektumzárat és verziózást ismer (ellenőrizendő); EU-régió van (ellenőrizendő) | kiszedési (egress) díj a visszaállításnál (ellenőrizendő) |
| **Cloudflare R2** (S3-kompatibilis) | csak konfiguráció; a kiszedés díjmentességét hirdetik (ellenőrizendő); objektumzár-szabály (ellenőrizendő) | az alkalmazás S3-ja is Cloudflare lehet: akkor külön fiók kell, különben nem „más fiók” |
| Másik EU-s S3-kompatibilis szolgáltató | csak konfiguráció | egyedi ellenőrzés kell (objektumzár, díj, tartósság) |
| SFTP/tárdoboz (pl. szolgáltatói storage box) | olcsó, külön gép | az `ft-backup` most csak S3-at és (a 2. PR után) helyi lemezt ismer; az rclone SFTP-t tudja, de ez új munka és nincs kipróbálva |
| Helyi lemez a VPS-en (2. PR) | azonnal használható, a szolgáltató kiválasztása nélkül | **nem katasztrófa-másolat**: a VPS elvesztésével a mentés is elvész. Csak átmeneti, a pilot indításáig |

**Javaslat (a döntés előtt):** B2 vagy R2 az EU-régióban, külön fiókban és külön, csak a mentési bucketre szóló kulccsal, objektumzárral (D4). A helyi lemez csak átmenetként, a go-live előtt kicserélendő.

**Döntés (2026-12-10, az Owner döntéseként a koordináló szál közvetítésében; az Owner közvetlen megerősítése a kulcsok átadásakor várható):**

- **A mentés külső helye: Hetzner Object Storage.** Független a VPS szolgáltatójától (Hostman), ezért teljesül a „más szolgáltató” feltétel; az S3-kompatibilis API miatt az `ft-backup` csak konfigurációt kap (`FT_BACKUP_S3_ENDPOINT`, `FT_BACKUP_S3_REGION`, `FT_BACKUP_S3_BUCKET`, `FT_BACKUP_S3_PREFIX`, `FT_BACKUP_S3_PATH_STYLE`, a kulcspár a `backup.env`-ben), kódváltozás nincs.
- **Az alkalmazás fájljai: Hostman S3** (az `AWS_*` változók). A kettő különböző szolgáltató és fiók.
- A hozzáférési kulcsokat az Owner adja át; a tárba, a naplóba és a chatbe nem kerülnek (`backup.env`, `0600`).
- **Még nyitott, a Hetzner Objektumtárra vonatkozóan, kipróbálásig ellenőrizendő:** a régió és a végpont címe (EU-régió legyen), a path-style végpont működése az `rclone` S3 `Other` szolgáltatójával, az objektumzár/verziózás támogatottsága és a `prune` törlésével való összhangja (D4), a díjak, a throttling és az 5xx-hibák kezelése, az adatfeldolgozók listájába vétel (DPA). A teljes mentési próba (B1–B11, [`vps-acceptance.md`](vps-acceptance.md)) a kiválasztott tárhelyen lefuttatandó; **eddig valódi S3-szolgáltatón semmi nincs kipróbálva** ([`../backup.md`](../backup.md) 8. pont).
- A [`owner-decisions.md`](owner-decisions.md) (pilot) D1 pontja ugyanezt a döntést rögzíti (2026-12-10-i frissítés); a mentés részleteiben ez a fájl a mérvadó.

## D2. Az `APP_KEY` és az `app.env` további titkainak őrzése

Az `app.env` nincs a mentésben (`app-key-rotation.md` 1. pont). Az `APP_KEY` nélkül az új gépen visszaállított adatbázisban a `tenants.secrets`, a számlázó- és NAV-hitelesítők és a 2FA-adatok olvashatatlanok; a Tulajdonos 2FA kötelező, így a Tulajdonosok kizáródhatnak. A többi, adatbázison kívüli titok is elvész: a `PASSKEYS_USER_HANDLE_SECRET` (a passkey-ek érvénytelenek), a `BILLING_IDENTITY_KEY` (a próba-egyszeriség HMAC-azonosítói nem ellenőrizhetők), valamint a környezetből jövő külső kulcsok (`NAV_*`, Stripe, ha lesz). Az `ft-bootstrap secrets` csak akkor generál, ha az `app.env` nincs meg, és az `APP_KEY` jelszókezelőbe tételére figyelmeztet; a többi titok őrzése nincs előírva.

| Lehetőség | Mellette | Ellene |
|---|---|---|
| (a) Jelszókezelő (Tulajdonos) + kinyomtatott, zárt helyen tartott példány | egyszerű, nincs új kód; a VPS-től és a mentési tárhelytől független | emberi fegyelem kell; a kulcs-történet (`APP_PREVIOUS_KEYS`) is menjen mellé; egy ember egyetlen hibapont |
| (b) Az `app.env` titkosított pillanatképe a mentési bucketben, a mentés címzettjeire (próbakulcs és offline kulcs) | automatikus, mindig a mentéssel egyidős | a **VPS próbakulcsa is feloldja**: a VPS feltörése után a bucketből is elérhető (a VPS-en amúgy is ott van az `APP_KEY`) |
| (c) Az `app.env` pillanatképe csak az **offline** kulcsra titkosítva | a VPS-kulcs nem old fel; automatikus | új kód kell (nincs); a próba nem tudja ellenőrizni az olvashatóságot |

**Javaslat:** (a) kötelezően, **az egész `app.env` titkos értékeire** (nem csak az `APP_KEY`-re), mellé (c) külön PR-ként, ha a Tulajdonos jóváhagyja. A (b)-t nem javaslom. A 3. PR a titkosított mezők visszafejthetőségét a próbában ellenőrzi, így az `APP_KEY` hiánya a havi próbán kiderül.

## D3. Az age offline kulcs és az aláírókulcs nyilvános része

Az offline helyreállító kulcs nélkül, a próbakulcs elvesztésekor a mentések nem állíthatók vissza (`backup.md` 4. pont). Kérdés: hol és kinél van, van-e második példány.

| Lehetőség | Megjegyzés |
|---|---|
| Jelszókezelő + nyomtatott példány, egy személy (Tulajdonos) | egy hibapont |
| Ugyanez + egy megbízott személynél lezárt példány | két hibapont-tűrés; a megbízott személy a Tulajdonos döntése |

**Javaslat:** a második, és **az offline helyreállító kulcs és az `APP_KEY` (az `app.env` titkai) ne ugyanabban a jelszókezelő-tárban (fiókban) legyen**: különben egy fiók elvesztése vagy kompromittálása a mentést és a visszafejtéséhez szükséges kulcsot együtt viszi. Két külön tár, lehetőleg két külön kulcsőrző személy vagy hely. Ez egyezik a pilot [`owner-decisions.md`](owner-decisions.md) D2 pontjának ajánlásával (ott a döntés még nyitott). Évente (és kulcscserekor) a `FT_BACKUP_IDENTITY_FILE=<offline fájl> ft-backup restore latest --target offline` próbája (`backup.md` 4. pont).

## D4. Objektumzár és verziózás a mentési bucketen

Zsarolóvírus és rosszindulatú törlés ellen. A zárolási idő legfeljebb a legrövidebb megőrzési idő (a napi 7 nap) lehet, különben a `prune` törlése elbukik.

**Javaslat:** bekapcsolni, 7 napnál nem hosszabb zárolással; a valódi próbáját a VPS-átvétel végzi (`vps-acceptance.md`, B9). Kell: a D1 szolgáltató ismerje.

## D5. Megőrzés és a törölt személyes adat a mentésben

Az `ft-backup` 7 napi, 4 heti, 12 havi mentést tart. Egy bérlő törlése vagy egy érintetti anonimizálás után az adat a mentésekben a lejáratig (legfeljebb ~12 hónap) megmarad.

**Javaslat:** elfogadni, és az adatvédelmi tájékoztatóban kimondani (a törölt adat legfeljebb a mentési ciklus végéig marad a mentésekben, onnan nem kerül vissza az éles rendszerbe). A jogi szöveg a `legal-todo.md` hatáskörébe tartozik; jogi átnézés kell.

## D6. Riasztási csatorna

A `ft-monitor` a `backup`, `binlog` és (1. PR) `drill` ellenőrzésre riaszt, de a csatorna nincs kiválasztva (`operations/README.md`).

**Javaslat:** webhook (`ft-alert-webhook`, Slack vagy Mattermost) és a külső szívverés-figyelő (`FT_MONITOR_PING_URL_FILE`): ez jelzi azt is, ha a VPS vagy a monitor áll.

## D7. RPO és RTO

Döntve (2026-11-28): RPO ≤ 5 perc, RTO ≤ 30 perc. A szimulációban mért értékek a `backup.md` 7. pontjában; a valódi VPS-en igazolni kell (B3, B11). Nincs új döntés, a VPS-átvétel eredménye felülvizsgálhatja.

## D8. Bérlő-szintű visszaállítás

A terv a bérlői exportot írja elő; bérlői visszaállításról nem rendelkezik.

| Lehetőség | Mellette | Ellene |
|---|---|---|
| (a) Nincs önkiszolgáló visszaállítás; egy bérlő adatát a platform üzemeltetője kérésre a PITR-példányból (`ft-backup restore --until`) nyeri ki és javítja | nincs új kód, nincs bérlőhatár-kockázat; az üzemeltetés kézi | lassú, nem skálázódik |
| (b) Export–import: a Backup modul exportját új munkaterületbe lehet betölteni | bérlőhatár tiszta (új `tenant_id`, új azonosítók) | nagy új munka (hivatkozások, számviteli sorszámok, számlák); nincs terv |
| (c) Meglévő munkaterület felülírása exportból | – | adatvesztés és bérlőhatár-kockázat; **nem javaslom** |

**Javaslat:** (a) a pilot alatt; (b) csak a 2.x-ben, külön tervvel, ha az ügyféligény igazolja. A 4–5. PR ezért csak exportot ad.

## D9. A mentés kimaradásának kezelése

Ha a külső hely nem érhető el, a telepítés `refused` (kész). Döntés kell arra, hogy a kassza forgalmát a mentés kimaradása **nem** állítja le (javaslat), csak riaszt, és mennyi idő után kell a Tulajdonosnak kézzel közbeavatkoznia (javaslat: a `binlog` crit 15 perc után, a `backup` crit 26 óra után, a jelenlegi küszöbök).
