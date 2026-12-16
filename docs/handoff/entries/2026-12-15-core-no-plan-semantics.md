### 2026-12-15, Core szál, Core és Inventory: egységes „nincs csomag” szemantika (3. szelet)
- Készült:
  - **Tulajdonosi és Architekt-döntés (2026-12-15):** a `hasPlan()` megkerülés kivétele mindkét helyről, az Inventory `LocationQuota` érintése jóváhagyva.
  - Core: a `TenantInvitationService` a tagmeghívás létrehozását és elfogadását a `QuotaGate::within('users', …)`-ra bízza (a saját `memberLimitReached` és az `Entitlements` függőség megszűnt). Létrehozáskor a számlálás az aktív tagok és a meghívott kivételével a függő meghívások, elfogadáskor az aktív tagok; csomag nélkül a limit 0: a létrehozás 422 `email`, az elfogadás 409 `user_limit_reached`. A már tag újra-elfogadása változatlanul megy.
  - Inventory: a `LocationQuota::guard` a kaput mindig használja; az `Entitlements` függőség megszűnt. Csomag nélkül a `locations` limit 0, a létrehozás és az aktiválás `code` hibát ad.
  - Tesztek: a csomag nélküli bérlőt feltételező tesztek csomagot kapnak (`grantPlan` a Core, `tenantWithMember(withPlan: …)` az Inventory tesztsegédében); új esetek: csomag nélküli bérlő nem hívhat meg és nem fogadhat el meghívást, nem hozhat létre telephelyet.
- Szerződésváltozás: nincs (`Entitlements::hasPlan()` a szerződésben marad).
- Üzemeltetési következmény: csomag nélküli bérlő limitje minden kulcsra 0; a telepítés előtt a `ft:tenants:backfill-plans` lefut (expand-lépés), a kék-zöld átfedés után érdemes újra futtatni.
- Kipróbálva és nincs kipróbálva: lásd a PR leírását.
