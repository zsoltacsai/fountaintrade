# Az alkalmazás-fájlok tárolása: S3-kompatibilis lemez, átbillentés és visszagörgetés

Állapot: 2026-12-12. A bérlői fájlok (számla-PDF-ek, katalógus-képek, import-fájlok, bérlői adatexportok) egy **S3-kompatibilis privát vödörben** vannak. A kód szolgáltató-független: a vödör címét és kulcsait kizárólag környezeti változók adják, Hetzner-, Hostman- vagy AWS-specifikus ág nincs benne. A Tulajdonos döntése szerint a pilot **ideiglenesen a Hetzner Object Storage-ra** megy, mert a Hostman S3 késik; a Hostman S3-ra vagy az AWS S3-ra a tárolás bármikor átbillenthető ezen a lapon leírt módon. A pilot nem vár a Hostman S3-ra.

**Mi van kipróbálva és mi nem.** Helyben, Dockerben, RustFS-en (S3-kompatibilis) lefutott: a másolóparancs tesztjei, a próba (írás, visszaolvasás sha256-tal, törlés, névtelen olvasás vizsgálata) és a `ft:preflight` tárolási szakasza. **Valódi Hetzner Object Storage-on (nbg1) 2026-12-13-án a 2. pont „Mért tapasztalatok” szakasza szerinti próba lefutott**; Hostman S3-on és AWS S3-on semmi nincs kipróbálva. A Hetznerre vonatkozó állítások a mért részen túl (objektumzár támogatása, a két bucket külön projektbe tétele) **ellenőrizendők a szolgáltatónál**. A fennmaradó valódi lépések a [`go-live-checklist.md`](go-live-checklist.md) 7. pontjában vannak.

## 1. Beállítás (`app.env`)

| Változó | Szerep |
|---|---|
| `FILESYSTEM_DISK` | az alapértelmezett lemez; élesen `s3` (a `ft:preflight` `filesystem-default` ellenőrzése) |
| `APP_FILES_DISK` | a katalógus-képek, az import-fájlok és a számla-PDF-ek lemeze; alapérték a `FILESYSTEM_DISK` értéke (éles telepítésben a compose `s3`-ra állítja). Csak akkor kell megadni, ha másik, a `config/filesystems.php`-ban definiált lemezre mutat |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | az **alkalmazás-fájlok** hozzáférési kulcsa; csak erre a vödörre (lásd 2. pont) |
| `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ENDPOINT` | régió, vödör, a szolgáltató S3-végpontja |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `true`, ha a szolgáltató path-style címzést kér (lásd a szolgáltató leírását); egyébként `false` |
| `AWS_URL` | nem használt a privát fájloknál: **üresen marad** (nyilvános alap-URL-t nem adunk meg) |
| `AWS_TARGET_*` | **csak migráció alatt**: az új vödör adatai (`AWS_TARGET_ACCESS_KEY_ID`, `…_SECRET_ACCESS_KEY`, `…_DEFAULT_REGION`, `…_BUCKET`, `…_ENDPOINT`, `…_USE_PATH_STYLE_ENDPOINT`); a `s3_target` lemezre mutatnak |
| `INVOICING_PLATFORM_OBJECT_LOCK_ENABLED`, `…_MODE` | a platformszámlák objektumzára ([`owner-decisions.md`](owner-decisions.md) D28); pilotban kikapcsolva |

A `compose.prod.yaml` ezeket az `app`, a `worker` és a `scheduler` konténereknek is átadja. Egy változót csak az `app.env`-ben kell módosítani, a titok nem kerül a tárba, a naplóba vagy a jegyzőkönyvbe.

## 2. Hetzner Object Storage (ideiglenes alkalmazás-tároló)

1. A szolgáltató vezérlőpultján **privát** vödör (nyilvános olvasás nincs bekapcsolva; ne kapjon se nyilvános olvasási szabályt, se listázási jogot). A vödör neve az alkalmazás-fájloké (például `vendolum-files`), **nem** a mentésé.
2. **Külön hozzáférési kulcspár az alkalmazás-fájloknak**: ez az `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY`. **Nem** a mentés kulcsa (`FT_BACKUP_S3_*`, [`backup-owner-decisions.md`](backup-owner-decisions.md) D1): a mentés külön vödörbe, külön kulccsal megy, hogy az alkalmazás kulcsának kiszivárgása vagy hibája ne érje el a mentést, és fordítva.
3. **Ellenőrizendő a szolgáltatónál:** ha a hozzáférési kulcs a projekt összes vödrére érvényes (nem vödrönként szűkíthető), akkor a mentési vödör és az alkalmazás-vödör **külön projektbe** kerül, különben a „külön kulcs” nem ad elkülönítést. Ezt a Tulajdonos a vezérlőpulton nézi meg; addig a kulcs-elkülönítés nem tekinthető teljesítettnek.
4. **A mentés és az alkalmazás-fájlok ugyanannál a szolgáltatónál** (amíg a Hostman S3 késik, mindkettő Hetzner): a mentés alapelve („más szolgáltató vagy legalább más fiók”, [`../backup.md`](../backup.md) 2. pont) ilyenkor **csak külön fiókkal vagy projekttel** teljesül, és egy szolgáltatói kiesés mindkettőt érintheti. Ez ideiglenes, vállalt kockázat, a Tulajdonos elfogadása kell; a Hostman S3-ra átbillentés (a lap 4. pontja) helyreállítja az elvet.
5. Végpont, régió, címzési mód: a szolgáltató leírása szerint az `AWS_ENDPOINT` (**`https://` sémával**), `AWS_DEFAULT_REGION`, `AWS_USE_PATH_STYLE_ENDPOINT` értékekbe (a Hetzner végpontja helyszínenként más, például `https://nbg1.your-objectstorage.com` régió `nbg1`; mért: `false` címzési mód működik; az érték nem titok, de nincs a tárban sem, a Tulajdonos adja).
6. Objektumzár (Object Lock): a **vödör létrehozásakor** kell bekapcsolni, utólag nem mindenhol lehet; a pilotban a platformszámlák zárja kikapcsolva marad (D28), a szolgáltató támogatását az élesítés előtt ellenőrizni kell.
7. Az AWS SDK újabb kiadásai alapból ellenőrzőösszeget küldhetnek a feltöltésekhez, amelyet néhány S3-kompatibilis szolgáltató nem fogad el: ha a `ft:preflight` `app-files-roundtrip` ellenőrzése `InvalidRequest`/`XAmzContentSHA256Mismatch` jellegű hibát ad, ez az első gyanú (a javítás külön, ellenőrzött PR).

### Mért tapasztalatok (Hetzner Object Storage, nbg1, 2026-12-13)

A Tulajdonos által létrehozott privát vödrön, az alkalmazás-fájlok külön kulcsával, a repón kívül futtatott próba (a kulcsfájlokat a futás végén töröltük; a bucket neve és a kulcsok nincsenek a tárban):

| Mit | Eredmény |
|---|---|
| végpont | `https://nbg1.your-objectstorage.com` (régió: `nbg1`); **az `AWS_ENDPOINT`-nak `https://`-sel kell kezdődnie**: séma nélkül a kliens `UnresolvedEndpointException`-nel megáll |
| címzési mód | `AWS_USE_PATH_STYLE_ENDPOINT=false` (virtual-host stílus) működik |
| írás, visszaolvasás, listázás, törlés | működik; a visszaolvasott tartalom sha256-ja egyezik, a törlés után az objektum nem található |
| az AWS SDK alap ellenőrzőösszege | nem okozott hibát (a 2. pont 7. alpontjának gyanúja ezen a szolgáltatón nem igazolódott) |
| névtelen hozzáférés | objektum olvasása, a vödör listázása és névtelen írás: mind `403`; a vödör ACL-jén nincs csoport-jogosultság, a policy státusz `IsPublic=false` |
| presigned URL | az érvényesség alatt `200` és egyező tartalom; lejárat után `403` |
| többrészes feltöltés | 5 MiB + 1 MiB, a visszaolvasott tartalom sha256-ja egyezik; a megszakítás (abort) működik |
| `ft:preflight` tárolási szakasza | `app-files-disk`, `app-files-consistency`, `app-files-roundtrip`, `app-files-private`: mind `OK` |
| `/health` storage ellenőrzés, privát PDF írás, `temporaryUrl` | `OK`, `200` |
| verziózás | **sosem volt bekapcsolva** |
| Object Lock | **nincs bekapcsolva** (`ObjectLockConfigurationNotFoundError`): a D28 platformszámla-zár ([`owner-decisions.md`](owner-decisions.md)) ezen a vödrön **nem használható**; az Object Lock a vödör létrehozásakor kapcsolható be, utólag nem biztos, hogy lehet. Ha a platformszámlák zárja kell, új, zárral létrehozott vödör kell, és előbb a szolgáltatónál ellenőrizendő a támogatás (ez nincs igazolva). A pilotban a zár kikapcsolva marad |
| kulcs-hatókör | a kulcs **3 vödröt lát** (`ListBuckets`): projekt-szintű, nem vödrönként szűkített. A 3. alpont szerint a mentési vödör **csak külön Hetzner-projektben** ad valódi elkülönítést; különben a „külön kulcs” nem védi a mentést, és ez vállalt kockázat (Tulajdonosi elfogadás kell) |
| maradék | a próba után nem maradt objektum, verzió vagy törlési jelölő |

**Nem lett kipróbálva:** a `ft:storage:migrate` két valódi vödör között; nagy fájlok és teljesítmény; életciklus-szabályok; a mentési vödör és kulcsa; a hálózat a valódi VPS-ről; CORS; felületi lépések (számla-PDF, kép és import feltöltése) valódi vödörrel.

**Kulcsrotálás:** a próbához átadott kulcs a Hetzneren érvényes maradt. Ha nem ez lesz az éles `app.env` kulcsa, a Tulajdonos vonja vissza; ha ez lesz, az **élesítéskor új kulcspárra cseréljük** (új kulcs a Hetzner vezérlőpultján, az `app.env` `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` cseréje, újraindítás, `ft:preflight`, a régi kulcs törlése), mert a próba kulcsa egy fejlesztői gépen át ment.

## 3. Ellenőrzés: `ft:preflight`

A `ft:preflight` **tárolási szakasza** (azonosítók: `app-files-disk`, `app-files-consistency`, `app-files-roundtrip`, `app-files-private`; részletek: [`preflight.md`](preflight.md)):

- minden alkalmazás-fájl lemez S3-kompatibilis (nem helyi), és ugyanaz a lemez;
- a próba egy véletlen objektumot ír, visszaolvassa, **sha256-tal összeveti**, majd törli (és ellenőrzi, hogy eltűnt);
- **névtelen (aláírás nélküli) olvasás** az objektumra és a vödör listájára: ha bármelyik válaszol 2xx-szel, a vödör nyilvános, `FAIL`; ha a kérés nem tud lefutni, `WARN` (a vödör szabályait kézzel kell megnézni).

A névtelen vizsgálat a vödör **beállítását** nem olvassa, csak azt nézi, mit enged egy aláíratlan kérés; ez szolgáltató-független, de nem helyettesíti a vezérlőpult átnézését.

## 4. Átbillentés másik szolgáltatóra (Hostman S3, AWS S3, bármely S3-kompatibilis)

A DB-ben tárolt útvonalak (`pdf_path`, `source_path`, kép-verzió, export-útvonal) **relatívak a vödrön belül** és változatlanok maradnak: az átbillentés **másolás + környezeti változók cseréje**. A másoló parancs **sosem töröl a forrásból**.

1. **Előkészítés:** az új vödör létrehozása (privát; külön kulcs csak erre a vödörre; ha az új helyen objektumzár kell, a létrehozáskor); az `AWS_TARGET_*` változók az `app.env`-be; a konténerek újraindítása/új kiadás, hogy a `s3_target` lemez látható legyen.
2. **Próba, száraz futás** (nem ír semmit; a már ott lévő objektumokat összeveti sha256-tal): `docker compose … exec -T app-<szín> php artisan ft:storage:migrate s3 s3_target` (a hívás pontos alakja: [`preflight.md`](preflight.md) „Futtatás”). Kimenet: fájlok száma, másolandó, azonos, ütköző, hibás; `-v` minden fájlt kiír. **Ütközés** (a célban azonos kulcson más tartalom) nem íródik felül: kézzel kell kivizsgálni.
3. **Első másolás** üzem közben (a rendszer fut): `… ft:storage:migrate s3 s3_target --execute`. Minden fájlt a forrásból olvas, a célba ír, a célt **visszaolvassa és sha256-tal ellenőrzi**; eltérésnél a célban a hibás példányt törli és `failed`-et jelez. **Idempotens és folytatható**: megszakadás után ugyanaz a parancs folytatja, a kész fájlokat `identical`-ként átugorja. Prefix szerint is futtatható: `--prefix=tenants/12`.
4. **Átállási ablak:** `ft-deploy maintenance on` (az edge a karbantartási oldalt adja, a felületi írások leállnak); a **háttérfeladatok még írhatnak** (például a számla-PDF archiválása), ezért várni kell, amíg a `php artisan ft:queue:idle` kilépési kódja 0 (a sorfeladat-feldolgozó leállításának módját valódi VPS-en még nem próbáltuk ki), majd egy **második** `--execute` futás (csak az első óta keletkezett fájlokat másolja), végül a **száraz futás ellenőrzésül** (`would copy: 0, conflict: 0, failed: 0` kell).
5. **Csere:** az `app.env`-ben az `AWS_*` az új vödör adataira, az `AWS_TARGET_*` törlése, `APP_FILES_DISK` és `FILESYSTEM_DISK` marad `s3`; új kiadás/újraindítás (a változók a konténerindításkor érvényesülnek).
6. **Igazolás:** `ft:preflight` (`app-files-roundtrip`, `app-files-private` `OK`), `ft-deploy maintenance off`, egy ismert számla-PDF és egy katalógus-kép megnyitása a felületen. A **régi vödröt legalább 30 napig megtartjuk, érintetlenül**: törlése külön, dokumentált, Tulajdonosi döntés.
7. **Objektumzár:** a másolás a szolgáltatói megőrzési zárat **nem viszi át**. Ha a platformszámlák zárja be van kapcsolva (`INVOICING_PLATFORM_OBJECT_LOCK_ENABLED=true`), a parancs `--execute`-tel megtagadja a futást, kivéve a `--without-object-lock` kapcsolóval (ezt a Tulajdonosnak el kell fogadnia, mert a megőrzés a célvödörben nem lenne zárolva): ilyenkor a szolgáltató saját replikációját használjuk, vagy a platformszámlák PDF-jét az új vödörben kell zár alatt újra kiírni.

## 5. Visszagörgetés

- **Az átállás előtt** (1–4. lépés): nincs teendő, csak az `AWS_TARGET_*` törlése; a forrás nem változott.
- **Az átállás után, ha az új vödörrel baj van:** a régi vödör érintetlen. Az `app.env`-ben visszaállítjuk a régi `AWS_*` értékeket, és újraindítjuk. Ha közben az új vödörbe már kerültek új fájlok, azokat **előbb visszamásoljuk** (az `AWS_*` az új, az `AWS_TARGET_*` a régi vödörre mutat, `ft:storage:migrate s3 s3_target --execute`), csak utána cseréljük a változókat. Ha a visszamásolás nem lehetséges, az új fájlok a régi vödörben hiányoznak: ezt az átállás előtt vállalni kell, ezért az átállási ablak rövid.
- A visszagörgetés után `ft:preflight` és egy ismert PDF megnyitása.

## 6. A mentéstől való elkülönítés

- A mentés a `/etc/fountaintrade/backup.env`-ből dolgozik: **saját vödör, saját kulcs** (`FT_BACKUP_S3_*`); az alkalmazás-vödröt csak **olvassa** (az alkalmazás kulcsával, tükrözésre).
- Az `ft-backup` indulás előtt ellenőrzi, hogy a mentési vödör **nem azonos** az alkalmazás-vödörrel (azonos végponton), és hogy a mentési kulcs **nem azonos** az alkalmazás kulcsával; ha igen, `failed` állapottal megáll („the backup bucket is the application files bucket”, „the backup access key is the application files access key”). A hiba nem titkot ír ki.
- Átbillentés után az `AWS_*` az új vödör, a mentés ezt tükrözi tovább: a `backup.env` nem változik. A `FT_BACKUP_S3_PREFIX` új mentési előtagot csak a [`../backup.md`](../backup.md) szerint kell váltani.

## 7. Korlátok

- A másoló parancs a vödör teljes listáját folyamatosan járja be (nem tölti be egyszerre), de **egyetlen szálon** másol: nagy vödörnél (néhány 10 GiB felett) lassú; a mérés valódi szolgáltatón nincs meg.
- A fájlok a másolás idején még változhatnak (üzem közben): ezt a második, átállási futás zárja le; a futás **nem zárolja** a vödröt.
- A forrás- és a célvödör ugyanazon a helyen (azonos végpont és vödör) nem engedélyezett; a parancs megtagadja.
- A parancs csak a vödör tartalmát (kulcsot, tartalmat) másolja; az objektumok szolgáltatói metaadatait (egyedi címkék, verziók, zár) nem.
