# Adatmegőrzési nyilvántartás (7a. S6, D3)

A nyilvántartás minden személyes adatot tartalmazó adatkörhöz megmondja, meddig őrizzük, milyen jogalapon, mi történik utána (törlés vagy anonimizálás), van-e számviteli kivétel, és melyik parancs vagy mechanizmus kényszeríti ki. A szövegek és az időtartamok **tervezetek** a jogi jóváhagyásig; a számviteli idők közül csak a magyar (8 év, Sztv. 169. §) ellenőrzött (`docs/data-protection.md`, S2).

## Hol van

- Szabályok: `modules/Core/config/retention.php` (`core_retention.rules`); minden szabály egy `Contracts\Privacy\RetentionRule` (azonosító, modul, adatkör, időtartam fajtája, nap, jogalap, művelet, számviteli kivétel, kikényszerítő parancs, megjegyzés).
- Bővítés: a modulok saját szabályt a `Contracts\Privacy\RetentionRuleSource` szerződéssel és a `RetentionRuleSource::TAG` (`core.privacy.retention-rules`) container-címkével adhatnak (mint az `ImportTarget`); ugyanazzal az azonosítóval két szabály nem lehet (`LogicException`).
- Lekérdezés: `Contracts\Privacy\RetentionPolicy` (`rules()`, `rule($id)`, `earliestDeletion($ruleId, $recordedAt, $countryCode)`, `mayDelete(...)`). A számviteli szabályok időtartama az S2 jogrendszer-profiljából jön (országkód szerint); az S7 és az S8 ezt hívja, mielőtt töröl vagy anonimizál.
- Jelentés: `docker compose exec app php artisan ft:retention:report [--country=HU] [--json] [--strict]`. A `--strict` hibával tér vissza, ha egy időalapú szabálynak nincs működő takarítása.

## Időtartam-fajták és állapotok

| Fajta | Jelentés | Állapot a jelentésben |
|---|---|---|
| `days` | rögzített nap, a konfigurációból (az érték 0: a takarítás ki van kapcsolva) | `enforced`, ha a megadott parancs létezik; `missing command`, ha nem; `gap`, ha nincs parancs |
| `accounting` | a számviteli megőrzési idő az ország szerint | `retained (accounting)`: **automatikus törlés nincs** |
| `account_lifetime` | amíg a fiók/bérlő fennáll; kérelemre vagy a bérlő törlésekor töröljük/anonimizáljuk | `on request` (S7, S8) |
| `framework` | a keretrendszer lejáratja (munkamenet, jelszó-visszaállító token) | `framework` |

## A szabályok (a konfiguráció a mérvadó)

| Szabály | Idő | Jogalap | Művelet | Kikényszerítés |
|---|---|---|---|---|
| `core.audit_logs` | 365 nap | jogos érdek | törlés | `ft:audit:prune` |
| `core.audit_access_logs` | 730 nap (a `privacy.access.*` bejegyzések külön ablaka) | jogos érdek | törlés | `ft:audit:prune` |
| `core.consent_logs` | 730 nap | jogi kötelezettség (elszámoltathatóság) | törlés | `ft:consent:prune` |
| `core.notifications` | olvasott 90 nap (az olvasástól számítva) | jogos érdek | törlés | `ft:notifications:prune` (új) |
| `core.notifications_unread` | olvasatlan 365 nap (a létrehozástól számítva) | jogos érdek | törlés | `ft:notifications:prune` (ugyanaz a parancs) |
| `core.tenant_exports` | 7 nap (a letöltési ablak) | jogos érdek | törlés | `ft:tenant-exports:prune` (S8) |
| `core.invitations` | lejárat vagy elfogadás után 30 nap | jogos érdek | törlés | `ft:invitations:prune` (új) |
| `core.users`, `core.tenants` | amíg a fiók fennáll | szerződés | törlés / anonimizálás | kérelemre (S7), a bérlő törlésekor 30 nap haladék után (S8, `ft:tenants:purge`) |
| `core.sessions`, `core.password_resets` | keretrendszer | szerződés | törlés | `framework` |
| `core.failed_jobs` | 14 nap | jogos érdek | törlés | `queue:prune-failed` (ütemezve) |
| `import.files` | 7 nap (a főkönyv 90) | szerződés | törlés | `ft:import:prune` |
| `customers.customers` | amíg a bérlő fennáll | jogos érdek | anonimizálás | kérelemre (S7); a számlán a pillanatkép marad |
| `invoicing.invoices` | számviteli idő | jogi kötelezettség | törlés a határidő után | a személyes pillanatkép anonimizálása a határidő után: `ft:retention:anonymize-expired` (a platform-bérlő számláinál a kiállítástól számított `INVOICING_PLATFORM_RETENTION_YEARS`, alap 13 év után; a PDF törlése ugyanekkor: `ft:invoicing:prune-pdfs`, jogi tartás: `ft:invoicing:legal-hold`); a számla maga a munkaterülettel együtt: `ft:tenants:finalize`; a tárolt PDF-másolat a bérlő törlésének végrehajtása után `INVOICING_TENANT_EXPORT_DAYS` (90) nap múlva törlődik: `ft:invoicing:prune-tenant-pdfs` (az ablakban `ft:invoicing:export-tenant-pdfs`) |
| `invoicing.api_calls` | 180 nap | jogos érdek | törlés | `ft:private-api:prune-calls` |
| `ai.tool_calls` | 180 nap | jogos érdek | törlés | `ft:ai:prune-calls` |
| `ai.action_proposals` | 90 nap a lezárás után (`ai.proposals.retention_days`); függőben legfeljebb 24 óra | jogos érdek | törlés | `ft:ai:expire-proposals` (óránként) |
| `pos.sales`, `purchasing.receipts` | számviteli idő | jogi kötelezettség | törlés a határidő után | a személyes hivatkozások és a sorok leírásának anonimizálása a határidő után: `ft:retention:anonymize-expired`; a rekord a munkaterülettel együtt: `ft:tenants:finalize` |
| `manufacturing.completions` | számviteli idő | jogi kötelezettség | anonimizálás | a rögzítő és a szabad szöveges ok törlése a határidő után: `ft:retention:anonymize-expired` (a modul `ExpiredCompletionAnonymizer`-e; a szabály a modul `RetentionRuleSource`-áról jön, nem a konfigurációból) |
| `manufacturing.orders`, `manufacturing.boms` | amíg a munkaterület fennáll | szerződés | anonimizálás / törlés | a munkaterület törlésekor (`ft:tenants:purge`), kérelemre a `ManufacturingTenantData` |
| `pos.offline_conflict_email` | 14 nap (`pos.offline.conflict_email_days`) | hozzájárulás | anonimizálás | `ft:pos:scrub-conflict-emails` (naponta); elfogadáskor, elutasításkor és eszköz visszavonásakor azonnal törlődik |
| `cash.records`, `inventory.movements`, `receipt_data.submissions`, `billing.subscriptions` | számviteli idő | jogi kötelezettség | törlés a határidő után | nincs rekord-szintű anonimizálás (nyitott); a munkaterülettel együtt: `ft:tenants:finalize` |
| `purchasing.suppliers` | amíg a bérlő fennáll | jogos érdek | anonimizálás | kérelemre (S7) |
| `billing.trial_claims` | 24 hónap | jogos érdek | törlés | `ft:billing:lifecycle:run` (`TrialClaims::prune`) |

## Mit tárol az AI hívásnapló

Az `ai_tool_calls` (`ai.tool_calls`, 180 nap, napi `ft:ai:prune-calls`) hívásonként egy sort tárol, **paraméter- és eredménytartalom nélkül**:

- a bérlő, a felhasználó azonosítója, a felület (`mcp`, `assistant`), a token azonosítója (`key_id`, nem a titok), a beszélgetés és a kérés azonosítója;
- az eszköz neve és kockázati osztálya (`read`, `read_personal`, `write`);
- a kanonizált bemenet HMAC-SHA-256 kivonata az alkalmazás kulcsával (a keresőszó nem fejthető vissza belőle, a kulcs cseréje után a régi kivonatok nem összevethetők);
- az eredmény (`ok`, `denied`, `invalid`, `error`, `limited`), a géppel olvasható ok, a visszaadott sorok száma, az időtartam és az időbélyeg.

A hívott személyes adat tartalma (pl. a keresett vevő neve) sem a naplóba, sem a hibaüzenetbe nem kerül; a személyes adat olvasását a Core hozzáférési naplója rögzíti (érték nélkül). A felhasználó azonosítója nem idegen kulcs, ezért a fiók törlését a napló nem akadályozza; a sorok a megőrzési idő után, illetve a bérlő törlésekor törlődnek.

Az `ai_action_proposals` (`ai.action_proposals`) a javaslat **titkosított paramétereit** (raktárhely, termék, előjeles mennyiség; szabad szöveg nincs) és az állapotát tárolja: a javaslattevő és a döntő felhasználó azonosítója, az állapot (`pending`, `executed`, `rejected`, `expired`, `failed`), a lejárat, a döntés ideje, a géppel olvasható hibaok és a létrejött készletmozgás azonosítója. A lejárt függő javaslatot az `ft:ai:expire-proposals` lezárja, a lezártat a megőrzési idő után törli; a bérlő törlésekor a sorok a munkaterülettel együtt törlődnek. A tartós nyom a Core auditjában marad (`ai.proposal.*`, paraméter nélkül) és az Inventory készletmozgásában.

## Nyitott pontok

- **Billing:** a lejárt próba-igényléseket (`billing_trial_claims`, `billing.claim_retention_months`, 24 hónap) a `ft:billing:lifecycle:run` törli (`TrialClaims::prune`); a futtató csak akkor ütemezett, ha a Billing életciklus-flagjei közül legalább egy aktív (`BillingServiceProvider`), ezért flag nélkül a takarítás sem fut. A jelentés a szabályt `enforced`-ként listázza.
- **Nem ellenőrzött számviteli idő:** az `ft:retention:anonymize-expired` és az `ft:tenants:finalize` csak ellenőrzött jogrendű (jelenleg HU) munkaterületre fut; a többit kihagyja és naplózza (`core_retention.allow_unverified_accounting_retention` felülírja, `docs/data-protection.md` 9. pont). A Pos eladás-, visszáru- és zárás-sorai, valamint a bevételezés sorai a leírásuk és a személyes hivatkozásaik tekintetében anonimizálódnak; nincs anonimizálás: Cash, Inventory, ReceiptData, Billing rekordjai, a számlasorok szabad szövege és a `pos_offline_conflicts` (ebből csak a vevő e-mail-címét törli a `pos.offline_conflict_email` szabály; a cím nem kötődik vevőhöz, ezért a `SalePersonalDataSource` nem is tudja megtalálni).
- **Lejárt export:** a bérlői export fájlja `core_retention.tenant_export_days` (7) napig érhető el, a lejártat az `ft:tenant-exports:prune` törli (`core.tenant_exports`, S8). A hozzáférési kérelem exportja (S7) nem tárolódik: a letöltés válaszában készül.
- **Bérlő törlése:** a törlési kérelem `core_retention.tenant_delete_grace_days` (30) napos haladékidő után fut le (`ft:tenants:purge`, S8); a számviteli sorok a törvényi ideig megmaradnak, a bérlő sora puha törléssel; a fizikai törlés a megőrzési idő után az `ft:tenants:finalize` (naponta), a rekordok személyes pillanatképének anonimizálása addig is az `ft:retention:anonymize-expired` (naponta) feladata (`docs/data-protection.md` 8. és 9. pont).
- **Érintetti kérelmek határideje:** az `ft:privacy:remind-deadlines` (naponta) a nyitott kérelmek határideje előtt `core_retention.request_reminder_days` (7) nappal és lejárat után egyszer értesíti a munkaterület tulajdonosait (9. pont).
- **Értesítések indexe:** az `ft:notifications:prune` két feltétele (`read_at < határ`, illetve `read_at IS NULL AND created_at < határ`) bérlő-szűrő nélkül fut, ezért a meglévő `(tenant_id, read_at)` index nem használható. Nagy `core_notifications` táblánál (több százezer sor) bővítő migrációval, online DDL-lel (`OnlineSchema`) kell egy `(read_at)` és egy `(read_at, created_at)` index; ez a szeletben szándékosan nincs megcsinálva (a takarítás darabolt, így index nélkül is helyes, csak lassabb). A policy (`core.notifications`, `core.notifications_unread`) és a parancs ugyanazt a két konfigurációs kulcsot használja (`notification_read_days`, `notification_unread_days`), az érték 0 az adott ablakot kikapcsolja.
- **Jogi jóváhagyás:** a jogalapok, az időtartamok (különösen a nem magyar számviteli idők, az olvasatlan értesítés, a hibás sorfeladat és a hozzájárulási napló ideje) jogászi és könyvelői jóváhagyásra várnak.
