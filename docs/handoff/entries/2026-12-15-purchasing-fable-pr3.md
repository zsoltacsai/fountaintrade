### 2026-12-15, fejlesztő szál, Purchasing: a Fable záró átvizsgálás javításai (PR3: alacsony találatok)
- Készült (javítva): részátvétel kerekítése (a lezáró részátvétel a maradékot veszi fel); jogosultság a validáció előtt (`FormRequest::authorize()`); inaktív és anonimizált beszállító az önálló bevételezésen; a 0 egységköltség nem lesz utolsó beszerzési ár; a sorszám-holtpont és a beszállító-törlés holtpont-gyanúja a PR1 újrapróbálkozásával és a PR2 zárolási sorrendjével kezelt.
- Kipróbálva: lásd a PR-leírást (`PurchaseReviewLowFindingsTest`).
- **Nem javított alacsony találatok, prioritás szerint:**
  1. **ÁFA-kulcs:** bármely 0–10000 bázispont elfogadott, nincs összevetve a bérlő ÁFA-kulcsaival: Core-szerződés kell hozzá (Architekt), a kulcslista olvasása.
  2. **Időzóna:** a riport-határok (`EloquentPurchaseReportSource`) és a szállítólevél-ütközés üzenetének dátuma UTC nap szerintiek; a hívó `ReportPeriod` időzónáját és a bérlő időzónáját meg kell nézni (a Reports modulban).
  3. **Kulcs nélküli kérések:** a rendelés létrehozásán nincs idempotencia-kulcs (dupla kattintás két piszkozat), az önálló bevételezés kulcs nélkül két bizonylatot adhat (dokumentált, 32. feltétel); javaslat: kulcs a rendelés létrehozására is, és a felület letiltja a gombot.
  4. **Megőrzési szabály:** a rendelésekre nincs külön szabály a `retention.php`-ban, a bevételezések szabálya alatt anonimizálódnak; ez dokumentált, de a szabálykulcs és az idők külön döntést érnek.
  5. **Teljesítmény:** a beszállítólista lapozatlan, a `PurchaseReceiptDirectory::between()` minden bizonylatot sorokkal tölt be, a végpontokon nincs sebességkorlát; pilot-méretben nem akadály.
  6. **Sorszám-számláló:** az `OrderNumbers` `insertOrIgnore` + `lockForUpdate` párosa megosztott zárat hagyhat; most az újrapróbálkozás kezeli, a szerkezet átalakítása (egyetlen `upsert`) nem történt meg.
  7. **Nulla egységköltség:** elfogadott marad (minta, ajándék), csak az utolsó ár javaslatból maradt ki.
- Nincs kipróbálva: a PR3 változtatásai a CI-terhelési kérés miatt helyben még nem futottak le tesztként (lásd a PR-leírást).
