# Audit napló és értesítési alap (1.9)

Ez a dokumentum a Core modul audit naplóját és az értesítési alapot írja le. A terv 3. pontja a Core-hoz teszi a tevékenységnaplót, a rendszeresemény-naplót és az értesítési központot; az 1.9 az alapot adja, a felület nem része.

## Táblák

| Tábla | Tartalom |
|---|---|
| `core_audit_logs` | Csak hozzáfűzhető eseménynapló. Egy sor egy művelet: ki, melyik bérlőben, mikor, mit tett, milyen azonosítóval, milyen kontextussal. |
| `core_notifications` | Bérlőhöz kötött Laravel database notification sorok (`CoreNotification`, a `DatabaseNotification` leszármazottja). |

**Döntés: nincs külön `core_system_events` tábla.** A platformszintű (bérlő nélküli) események a `core_audit_logs`-ban `tenant_id = NULL` értékkel szerepelnek. Indok: a sor alakja azonos, a naplózásnak egyetlen írási és egyetlen olvasási útja van, és a bérlői elkülönítést a `tenant_id = ?` szűrés adja (a `NULL` sorokat egy bérlő sem látja). Külön tábla akkor indokolt, ha a rendszeresemények más életciklust vagy más olvasási jogot kapnak (pl. üzemeltetői műszerfal); ez későbbi, bővítő migrációval megtehető.

### `core_audit_logs`

| Oszlop | Típus | Jelentés |
|---|---|---|
| `id` | bigint PK | |
| `tenant_id` | bigint, nullable | A bérlő, amelyben a művelet történt; platformszintű eseménynél `NULL`. Nincs idegen kulcs: a napló a bérlő törlése után is megmarad. |
| `actor_id` | bigint, nullable | A végrehajtó felhasználó azonosítója, ha van. |
| `actor_type` | string(32), nullable | `user` (a `actor_id` felhasználó), `system` (rendszer vagy parancssor, a végrehajtó a `context.actor` mezőben), `NULL` (nincs aktor). |
| `origin` | string(16), alapérték `ui` | Honnan indult a művelet: `ui` (ügyfélfelület, parancs és minden eddigi hívó), `api` (privát API), `channel` (csatorna-csatlakozó, webhook), `ai` (az AI eszköz-réteg vagy jóváhagyott javaslat, SZ11). Az `AuditEntry::$origin` és az `AuditFilter::$origin` kezeli; ismeretlen érték olvasáskor `ui`. |
| `action` | string(100) | Pontokkal tagolt műveletkulcs, pl. `auth.login`. |
| `subject_type`, `subject_id` | string(100), nullable | Az érintett objektum (user, tenant, role, tenant_invitation, feature_flag, module, entitlement_override). |
| `context` | json, nullable | A művelet részletei, **titok nélkül**. |
| `ip`, `user_agent` | string(45), string(255), nullable | A kérés metaadata, ha van kérés. |
| `occurred_at` | timestamp | A művelet ideje (az esemény saját időpontja, ha hordozza). |
| `created_at` | timestamp, nullable | A naplózás ideje. |

Indexek: `(tenant_id, occurred_at)`, `(action, occurred_at)`, `(subject_type, subject_id)`, `(tenant_id, origin, occurred_at)`.

### `core_notifications`

Laravel database notification séma, bérlői kötéssel: `id` (uuid), `tenant_id` (FK, cascade), `type`, `notifiable_type`/`notifiable_id`, `data` (json szöveg), `read_at`, időbélyegek; index `(tenant_id, read_at)`. A `CoreNotification` a `BelongsToTenant` traitet használja, ezért olvasáskor és létrehozáskor kötelező az aktív bérlőkontextus.

## Naplózott műveletek

| Action | Forrás | Bérlő | Aktor | Tárgy |
|---|---|---|---|---|
| `auth.login` | `Illuminate\Auth\Events\Login` | – (belépéskor még nincs bérlőválasztás) | user | user |
| `auth.logout` | `Illuminate\Auth\Events\Logout` | a kiválasztott bérlő | user | user |
| `auth.failed` | `Illuminate\Auth\Events\Failed` | – | a megtalált felhasználó, ha van | user, ha van |
| `auth.two_factor.failed` | `Laravel\Fortify\Events\TwoFactorAuthenticationFailed` (hibás kód a belépési kihívásnál és a beállítás megerősítésénél is; a kód nem kerül a naplóba) | a kiválasztott bérlő, ha van | user | user |
| `auth.two_factor.enrollment_started` | `Laravel\Fortify\Events\TwoFactorAuthenticationEnabled` (a titok létrejött, még nem éles) | a kiválasztott bérlő, ha van | user | user |
| `auth.two_factor.enabled` | `Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed` | a kiválasztott bérlő, ha van | user | user |
| `auth.two_factor.disabled` | `Laravel\Fortify\Events\TwoFactorAuthenticationDisabled` | a kiválasztott bérlő, ha van | user | user |
| `auth.two_factor.recovery_codes_regenerated` | `Laravel\Fortify\Events\RecoveryCodesGenerated` (csak újragenerálásnál; a megerősítéskor létrejövő első sorozatot az `enabled` fedi) | a kiválasztott bérlő, ha van | user | user |
| `auth.two_factor.recovery_code_used` | `Events\TwoFactorRecoveryCodeUsed` | – (belépéskor még nincs bérlőválasztás) | user | user; `context.remaining` a megmaradt kódok száma, a kód maga soha |
| `auth.two_factor.locked_out` | `Events\TwoFactorLockedOut` (a küszöb elérésekor egyszer) | a kiválasztott bérlő, ha van | user | user; `context.stage` (`challenge`, `confirmation`), `context.retry_after_seconds` |
| `auth.two_factor.reset` | `Events\TwoFactorReset` (Tulajdonos/Vezető állítja vissza a tag 2FA-ját) | bérlő | a visszaállító | user (a visszaállított tag) |
| `tenant.created` | `Events\TenantCreated` | az új bérlő | a regisztráló | tenant |
| `tenant.switched` | `Events\TenantSwitched` | az új bérlő | user | tenant |
| `tenant.invitation.created` | `Events\TenantInvitationCreated` | bérlő | a meghívó | tenant_invitation |
| `tenant.invitation.resent` | `Events\TenantInvitationResent` | bérlő | az újraküldő | tenant_invitation (az új meghívó) |
| `tenant.invitation.accepted` | `Events\TenantInvitationAccepted` | bérlő | az elfogadó | tenant_invitation |
| `tenant.invitation.revoked` | `Events\TenantInvitationRevoked` | bérlő | a visszavonó | tenant_invitation |
| `role.assigned` | `Events\RoleAssigned` | bérlő | a kiosztó | user |
| `role.revoked` | `Events\RoleRevoked` | bérlő | a visszavonó | user |
| `role.created` | `CustomRoleService::create` | bérlő | a létrehozó | role |
| `role.updated` | `CustomRoleService::update` | bérlő | a módosító | role |
| `role.deleted` | `CustomRoleService::delete` | bérlő | a törlő | role |
| `plan.changed` | `Events\PlanChanged` | bérlő | `context.actor` | tenant |
| `tenant.module.changed` | `Events\TenantModuleEntitlementChanged` | bérlő | `context.actor` | module |
| `tenant.entitlement.overridden` | `Events\TenantEntitlementOverridden` | bérlő | `context.actor` | entitlement_override |
| `feature_flag.changed` | `Events\FeatureFlagChanged` | bérlői hatókörnél a bérlő, egyébként platform | `context.actor` | feature_flag |
| `invoicing.nav_credentials.changed` | `Invoicing\Events\NavTechnicalUserCredentialsChanged` | bérlő | user (nincs, ha nem kérésből jön) | nav_technical_user (a bérlő azonosítója) |
| `invoicing.private_api.grant.created` / `.revoked` | `PrivateApiAccess::createGrant` / `revokeGrant` | platform (`tenant_id` NULL; a bérlő a `context.target_tenant_id`) | a platform admin | invoicing_api_grant |
| `invoicing.private_api.token.created` / `.rotated` / `.revoked` | `PrivateApiAccess::createToken` / `rotateToken` / `revokeToken` | platform (`tenant_id` NULL) | a platform admin | invoicing_api_token |
| `tenant.settings.updated` | `TenantSettingsController::update` | bérlő | user | tenant |
| `tenant.profile.created` | `TenantRegistrationService::register` | az új bérlő | a regisztráló | tenant_profile |
| `tenant.profile.updated` | `Events\TenantProfileUpdated` | bérlő | a módosító | tenant_profile (a bérlő azonosítója) |
| `tenant.access_mode.changed` | `Events\TenantAccessModeChanged` | bérlő | a módosító (vagy rendszer) | tenant |
| `purchasing.supplier.created` / `.updated` / `.deleted` | `Purchasing\Listeners\RecordPurchaseAudit` (`SupplierCreated` / `SupplierUpdated` / `SupplierDeleted`) | bérlő | a mentő user; importnál a futás létrehozója (a feltöltő, `created_by`) | purchasing_supplier (importnál `context.import_run_id`; érték: csak a beszállító neve) |
| `customers.customer.created` / `.updated` / `.deleted` | `Customers\Listeners\RecordCustomerAudit` | bérlő | a mentő user; importnál a futás létrehozója (a feltöltő, `created_by`) | customers_customer (importnál `context.import_run_id`) |
| `billing.subscription.granted` / `.canceled` | `Billing\Listeners\RecordBillingAudit` (`SubscriptionGranted` / `SubscriptionCanceled`) | bérlő | a platform admin (`actor_id`) | billing_subscription (a `public_id`; `context`: csomag, korábbi csomag és állapot, lejárat, az admin indoklása; e-mail, név, kártya- vagy titokadat nincs) |
| `billing.subscription.transition_rejected` | `Billing\Subscriptions\SubscriptionManager` (érvénytelen átmenet, esemény nélkül) | bérlő | a platform admin | billing_subscription (`context`: átmenet, korábbi állapot) |
| `billing.price_version.created` | `Billing\Events\PriceVersionCreated` | platform | a platform admin | billing_price_version |
| `billing.coupon.created` / `.deactivated` / `.code_revoked` / `.redeemed` / `.redemption_rejected` | `Billing\Events\Coupon*` (`BillingAuditEvent`) | platform; a beváltás a bérlő | a platform admin; a beváltó felhasználó | billing_coupon (nyers kód soha, a kudarc oka kódként) |
| `billing.setting.changed` | `Billing\Events\PlatformSettingChanged` | platform | a platform admin | billing_setting (Barát regisztráció kapcsoló, indoklással) |
| `billing.trial.started` / `.expired` / `.denied` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer (a `denied`: a regisztráló) | billing_subscription (a `denied` ok: `already_used` / `no_identity`, másik bérlő nélkül) |
| `billing.payment.failed` / `.recovered`, `billing.grace.expired`, `billing.comped.expired` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer (`source`: `system:scheduler` vagy a szolgáltató) | billing_subscription |
| `billing.subscription.activated`, `billing.payment.provider_canceled` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer (`source`: `provider:<szolgáltató>`) | billing_subscription (a webhook-feldolgozóból; a szolgáltatói adat és a titok nem kerül bele) |
| `billing.payment.mismatch` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer (a szolgáltatói webhook) | billing_checkout + a munkamenet azonosítója (hibakód, várt és szolgáltatói csomag/összeg/deviza, esemény-azonosító; kártya-, személyes adat nincs) |
| `billing.checkout.started` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | a Tulajdonos | billing_checkout + a munkamenet azonosítója (csomag, ciklus, deviza, szerveroldali összeg, árverzió, szolgáltató; kártya-, személyes adat nincs) |
| `billing.cancellation.scheduled` / `.withdrawn` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | a Tulajdonos (vagy a szolgáltató, `source`) | billing_subscription (hatályba lépés ideje; kártya-, személyes adat nincs) |
| `billing.cancellation.applied`, `billing.subscription.plan_changed` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer / a Tulajdonos | billing_subscription (`plan_changed`: az új csomag; a `billing.cancellation.applied` csak az ütemezett próba-lemondás próba végi életbe lépésekor keletkezik, fizetős úton a szolgáltatói törlés a `billing.payment.provider_canceled` eseményt adja) |
| `billing.payment.orphan_canceled` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer (webhook) | billing_subscription (esemény- és szolgáltatói azonosító; a szolgáltatói előfizetést a rendszer leállította, mert a helyi állapot nem fizetős vagy lemondott; kártya-, személyes adat nincs) |
| `billing.payment.duplicate_subscription` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer (webhook) | billing_subscription (esemény-, a kötött és a második szolgáltatói előfizetés azonosítója; a kapcsolatot a rendszer nem írta át, a kettős terhelés rendezése emberi döntés; kártya-, személyes adat nincs) |
| `billing.invoice.recorded` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | rendszer (a szolgáltatói webhook) | billing_invoice + a számla azonosítója (deviza, bruttó összeg, adókezelés, `livemode`, állapot; `reason`: `amount_mismatch`, ha a végösszeg eltér; kártya-, személyes adat nincs) |
| `billing.price_lock.granted` / `.released` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | a platform admin (parancs) vagy rendszer (`source`: `early_customer`) | billing_subscription (árverzió, deviza, lejárat, indoklás; kártya-, személyes adat nincs) |
| `billing.referral.attributed` / `.review` / `.rejected` / `.qualified` / `.reward_credited` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő (az ajánlott) | az ajánlott bérlő felhasználója (hozzárendelés) vagy rendszer | billing_referral (az ajánló bérlő azonosítója, az ok kódként: `tax_number_missing`, `referrer_not_paying`, `same_tax_number`, `review_expired`; a `.reward_credited` részletei: `party`, `months`, az ok a jegyzet; adószám, e-mail nincs) |
| `billing.webhook.reprocessed` | `Billing\Events\WebhookReprocessed` | platform | a platform admin | billing_webhook_event (szolgáltató, típus, korábbi állapot, indoklás) |
| `billing.subscription.suspended` / `.reactivated` | `Billing\Events\SubscriptionLifecycleEvent` | bérlő | a platform admin (vagy rendszer) | billing_subscription (indoklással) |
| `inventory.stock.changed` | `Inventory\Events\StockChanged` (`RecordInventoryAudit`) | bérlő | a mozgást rögzítő user | inventory_stock_movement (importból a `context.import_run_id` a futás azonosítója; cellaérték nincs benne) |
| `import.run.created` | `Import\Services\ImportUploader` | bérlő | a feltöltő user | import_run |
| `import.run.started` | `Import\Services\RunWorkflow::start` | bérlő | az indító user | import_run (profil használatakor `context.profile` és `context.profile_version`; cellaérték nincs) |
| `import.run.completed` / `.cancelled` / `.failed` | `Import\Services\RunProcessor` | bérlő | a futás létrehozója | import_run (számlálók vagy `failure_code`; cellaérték soha) |
| `import.run.revert_started` / `.revert_resumed` / `.reverted` / `.revert_failed` | `Import\Services\RunWorkflow::revert`, `Import\Services\RunReverter` | bérlő | a visszavonást indító user (`reverted_by`) | import_run (számlálók, `failure_code`; cellaérték soha) |
| `import.template.saved` / `.deleted` | `Import\Services\ImportAudit::recordTemplate` | bérlő | a mentő vagy törlő user | import_template (`context.target`; a hozzárendelés nincs benne) |
| `privacy.access.viewed` / `.listed` / `.exported` | `Contracts\Privacy\PersonalDataAccessLog` (`AuditPersonalDataAccessLog`) | az érintett bérlő (platform admin megtekintésnél a megtekintett bérlő) | a megtekintő user (`system`, ha nincs) | `customers_customer`, `core_member`, `core_tenant_profile`, `invoicing_invoice`; `context`: `purpose` (cél), `count` (rekordszám), `fields` (adatkörök: `identity`, `contact`, `address`, `tax_id`, `bank`), `filtered` (keresés), **érték soha**; ugyanaz az aktor+tárgy+cél 60 másodpercen belül egyszer naplózódik (`core_audit.access_dedupe_seconds`); külön megőrzés: `core_audit.access_retention_days` (730) |
| `import.file.deleted` | `Import\Services\RunWorkflow::deleteFile`, `ft:import:prune` | bérlő | user (kézi törlés) vagy nincs (lejárt, `context.reason = expired`) | import_run |

Import közben a célmodul meglévő sorai (például `customers.customer.created`, `purchasing.supplier.created`, `catalog.product.created` és `.updated`) a `context.import_run_id` mezőt is viszik, az aktor a futás létrehozója (a feltöltő, `created_by`; nem feltétlenül az indító); a próbafuttatás és az ellenőrzés nem ír ilyen sort.

A szerepkör- és tagságváltozás eseményeken át naplózódik (`RoleAssigned`/`RoleRevoked`); az egyedi szerepkör definíciójának változása és a bérlőbeállítás módosítása még nem ad ki közös eseményt, ezért ott a szolgáltatás, illetve a vezérlő naplóz közvetlenül. Indok: ezekre ma csak az audit reagál, egy új közös esemény üres felület lenne; amikor más modul (pl. admin felület) is figyelni fogja, eseménnyé alakítható.

A bérlőprofil módosítása (`tenant.profile.updated`) csak a módosított mezők neveit (`changed_fields`) naplózza; érték csak az időzónánál szerepel (`previous_timezone`, `timezone`), a kapcsolattartó neve, e-mail-címe és telefonszáma, a számlaértesítő cím soha. Ha egy mentés semmit sem változtat, nem kerül be sor.

A meghívó naplóbejegyzései (`created`, `resent`, `revoked`) a meghívó és a bérlő azonosítóját, a szerepet és az aktort hordozzák; a token és a nyers e-mail-cím soha, az e-mail-cím csak `email_hash` (SHA-256, kisbetűsítve és vágva) alakban, hogy a törölt meghívó is visszakereshető legyen. Az újraküldés (azonos bérlőn belül azonos címre újabb meghívó) a régi, még el nem fogadott meghívókat lecseréli; a `resent` bejegyzés `replaced_invitation_ids` mezője felsorolja a lecserélteket, az `invitation_id` az újat. Az újraküldés az új meghívóra a `created` bejegyzést is létrehozza.

A NAV technikai felhasználó mentése (`invoicing.nav_credentials.changed`) a `context.set` / `changed` / `removed` listában csak a mezők nevét (`login`, `password`, `tax_number`, `signing_key`, `exchange_key`) adja, értéket, hash-t vagy részletet soha; a nem változtató mentés nem naplózódik. A `context.environment` megnevezi a készletet (`test` vagy `production`). A bejegyzést a hitelesítőadat-tár (`NavTechnicalUserSettingsDirectory::save`) adja ki; a mentés egyetlen útja a NAV Incoming beállítási űrlapja, a ReceiptData csak olvassa a hitelesítő adatokat. A mezők körét a `NavTechnicalUserCredentials::FIELDS` állandó adja; az állandón kívüli kulcs nem kerül az auditba. Törlő művelet ma nincs; a `removed` jelzés akkor kerül be, ha egy mező üres értékre áll.

Nem naplózott, mert nem állapotváltoztató vagy mert a naplózás titkot hordozna: belépési űrlap beküldése nélkül semmi, jelszó-visszaállítás kérése (a token nem kerülhet naplóba), NAV adószám-lekérdezés, puszta olvasás (lista, részlet).

## Titokszabály

A `context` soha nem tartalmaz jelszót, tokent, API-kulcsot, adószámot, IBAN-t, bank- vagy kártyaadatot, `.env` értéket. Két réteg védi:

1. A hívó csak a szükséges mezőket adja át. A sikertelen belépés e-mail címét nem nyíltan, hanem `SHA-256(email_hash)` alakban naplózza, így a naplóból nem lehet felhasználólistát kinyerni.
2. Az `AuditContextSanitizer` a bejegyzés írása előtt kulcs szerint kitakarja az ismert érzékeny mezőket (`password`, `token`, `secret`, `api_key`, `tax_number`, `tax_id`, `iban`, `bank_account`, `pin`, `recovery_codes`, `signature` stb., és ezek `*_password`, `*_token`, `*_secret` végződésű változatait) `[REDACTED]` értékre, beágyazott tömbökben is.

## Hiba és bérlői elkülönítés

- A naplózás soha nem töri el a kérést: az `AuditLogger::record()` minden hibát elkap, a naplóba csak az action és a kivétel osztálya kerül (a kivételüzenet nem, mert az SQL-t vagy értéket hordozhat). A hallgatók (`RecordAuditEvent`, `RecordAuthenticationEvent`) ugyanígy védekeznek.
- A `Contracts\Audit\AuditLog::recent()` kizárólag a megadott (vagy az aktuális kontextus szerinti) bérlő sorait adja vissza; platformszintű (`tenant_id = NULL`) sorokat és más bérlő sorait nem. Bérlőkontextus nélkül üres listát ad.
- A `Contracts\Audit\AuditLog::recent()` explicit `tenantId` paramétere belső, kiszolgálóoldali hívásra való; a jövőbeli végpontnak a munkamenet bérlőjét kell átadnia, nem a kliens által küldött azonosítót.
- A bérlői olvasás a szerződésen át megy (`AuditLog::recent()`, az olvasó felületnek `AuditLogReader`); a táblához közvetlen lekérdezés csak a naplózóban, a takarító parancsban és a tesztekben van.

## Megőrzés

- `core_audit.retention_days` (`modules/Core/config/audit.php`, alapérték 365). A `0` vagy negatív érték kikapcsolja a takarítást.
- `ft:audit:prune` (`PruneAuditLogs`) kötegelve törli a megőrzési ablaknál régebbi sorokat; `--days=` felülírja a konfigurációt, `--dry-run` csak számol. A `scheduler` konténer naponta futtatja (`routes/console.php`).
- A parancs **nincs** a `deploy.contract_commands` listában: az a séma contract lépéseire való, az adatmegőrzés nem az. Nyitott kérdés, hogy a telepítőnek kell-e külön adattakarító lépést futtatnia.

## Értesítési alap

- Szerződés: `Contracts\Notifications\NotificationCenter` (`send`, `notificationModel`). Megvalósítás: `Notifications\NotificationService`, amely a Laravel notification csatornát használja, és a küldést a megadott (vagy az aktuális) bérlő kontextusában futtatja.
- A `User` a `Notifiable` traitet használja; a `notifications()` reláció a `core_notifications` táblára mutat, ezért `$user->notifications` és `$user->unreadNotifications` is a bérlői sorokat adja.
- Működő példa: a `TenantCreated` esemény után a `SendTenantWelcomeNotification` hallgató `TenantWelcomeNotification` értesítést küld a tulajdonosnak. A szöveg a címzett nyelvén, a `core::notifications.welcome.*` kulcsokból (`en`, `hu`) készül; a cím és a szöveg a küldéskor renderelődik, ezért a későbbi nyelvváltás nem írja át.
- Az értesítés nem kritikus: a hallgató a hibát naplózza, de a regisztrációt nem töri el.
- Az értesítési központ felülete (2.6) a lenti „Értesítési központ felülete” szakaszban van.

## Olvasó felület (2.6)

- Útvonal és kapu: `GET /app/audit` (`core.audit.index`), `core.audit-log` feature flag (alapból ki), `auth` + `verified` + `tenant` middleware és `Gate::authorize('core.audit.view')`. **A `core.audit.view` jogosultság új** (korábban nem volt audit-olvasási jog): alapból csak a Tulajdonosé (a `module.json` `roles` listája üres), egyedi szerepkörrel megadható; a Vezető, a Pénztáros és a Könyvelő alapból nem kapja. Indok: a napló a tagok tevékenységét mutatja, ezért a kiosztás a tulajdonos döntése.
- Olvasás: az új `Contracts\Audit\AuditLogReader` szerződésen át (`search(AuditFilter, page, perPage): AuditPage`, `actions()`), amelyet az `AuditLogger` valósít meg; a bérlő mindig a `TenantContext`-ből jön, soha a kérésből, kontextus nélkül üres az eredmény. Az `AuditLog` szerződés nem változott (a tesztek hamis megvalósításai érvényben maradnak). Platformszintű (`tenant_id = NULL`) és más bérlői sor soha nem látszik.
- Szűrők (mind opcionális, szerveroldali validációval, `AuditLogIndexRequest`): `action` (pontos egyezés; a választólista a bérlő saját műveleteiből áll, legfeljebb 200), `actor` (tag azonosítója), `from` / `to` (nap, a bérlő időzónájában: `[from 00:00, to+1 nap 00:00)`), `page` (1–1000). Lapozás: 25 bejegyzés/oldal, „újabbak / régebbiek”; összesítő darabszám nincs (nagy táblán drága), csak „van-e következő oldal”. Sorrend: `occurred_at`, `id` szerint csökkenő.
- Megjelenített mezők (`AuditEntryPresenter`): időpont (bérlői időzónában formázva), művelet, tárgy (típus és azonosító), végrehajtó (név csak akkor, ha a felhasználó tagja a bérlőnek; korábbi tag vagy ismeretlen aktor neve nem látszik; `system` aktor „Rendszer”), és a kontextusból **engedélyezőlistás** részletek (`role`, `system_role`, csomag- és modulmezők, `changed_fields`, időzóna, összegek és pénznem stb.; egyedi szerepkör eseményeknél a szerepkör neve és jogosultságai).
- **Nem jelenik meg**: IP-cím, user agent, `email_hash`, a kontextus bármely más kulcsa (pl. vevő- és vevőnév, számlavevő neve, `actor` szöveg, `reason`, szabad szöveges `reference`), a `tenant_id` és az `actor_id` kontextuskulcs (a végrehajtó azonosítója csak az `actor` objektumban van, a szűrőhöz). A teszt (`AuditLogPageTest`) rögzíti: tárolt személyes adatok és IP nem kerülnek a válaszba. Új kontextuskulcs csak az `AuditEntryPresenter::DETAIL_KEYS` bővítésével látszik, ezért az új naplózott művelet alapból nem szivárogtat.
- Export nincs (nincs CSV/JSON letöltő végpont; a teszt a `core.audit.*` útvonalakra is ellenőrzi, hogy csak egy GET végpont van). A megőrzési idő (`core_audit.retention_days`) az oldalon látszik.
- JSON: `Accept: application/json` kérésre `{entries, page, has_more}` (ugyanazokkal a mezőkkel, mint az Inertia-oldal `entries` propja).

## Értesítési központ felülete (2.6)

- Útvonalak (`core.notifications.*`, `core.notifications` feature flag, alapból ki; `auth` + `verified` + `tenant`): `GET /app/notifications` (lista, `filter=all|unread`, `page`, 20/oldal), `PATCH /app/notifications/{uuid}/read`, `POST /app/notifications/read-all`. Külön jogosultság nincs: a felhasználó mindig csak a saját, aktuális bérlőbeli értesítéseit éri el. Idegen felhasználó vagy más bérlő értesítésének olvasottnak jelölése 404.
- Szerződés: `Contracts\Notifications\NotificationInbox` (`unreadCount`, `page`, `markRead`, `markAllRead`), megvalósítás: `Notifications\DatabaseNotificationInbox` (a `CoreNotification` bérlői scope-ján és a címzett szűrésén át; bérlőkontextus nélkül üres/0/false). A `NotificationCenter` (küldés) nem változott.
- Csengő-számláló: az Inertia megosztott `unreadNotifications` prop (egész szám, closure-prop: minden teljes oldallátogatáskor kiértékelődik (egy `COUNT` lekérdezés), csak a részleges újratöltés hagyja ki; az olvasottnak jelölés átirányítása a teljes oldalt újra lekéri, ezért a csengő frissül; 0, ha nincs belépett felhasználó vagy a `core.notifications` flag ki van kapcsolva); a csengő (`NotificationBell`) a fejlécben a flag és a kiválasztott bérlő mellett látszik, 99 felett „99+”.
- A lista a `data.title` és `data.body` mezőt mutatja (500 karakterre vágva); a `data.url` csak belső, `/`-lel kezdődő, `//`, `\`, séma és szokatlan karakter nélküli útvonal lehet, különben nincs hivatkozás (nyílt átirányítás és `javascript:` ellen). Az értesítés szövege küldéskor készül (a címzett nyelvén), ezért a már tárolt szöveg nem fordítódik újra.
- A `TenantWelcomeNotification` szövege Vendolum névre változott (a felhasználónak látszó felületen nem szerepel a belső név); a már tárolt, régi szövegű sorok nem íródnak át.

A privát számlázó-API hozzáférés- és tokenbejegyzései (`invoicing.private_api.*`) platformszintűek: a `tenant_id` NULL, az érintett bérlő a `context.target_tenant_id`; a kontextusban `grant_id`, `key_id`, jogosultságok és lejárat szerepel, nyers token, titok vagy lenyomat soha. A bejegyzés a bérlő saját naplójában (`AuditLog::recent($tenantId)`) nem jelenik meg. A hívásnapló (`invoicing_api_calls`) nem audit: operatív napló törzs nélkül, 180 nap megőrzéssel.
