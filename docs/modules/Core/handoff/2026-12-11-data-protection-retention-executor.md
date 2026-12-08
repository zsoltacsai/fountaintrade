### 2026-12-11, Claude, Core: határidő-emlékeztető, lejárt rekordok anonimizálása, végleges eltávolítás (`feat/data-protection-retention-executor`)
- Készült: `Contracts\Privacy\{ExpiredRecordAnonymizer, ExpiredRecordRetention, TenantFinalization}`; `Privacy\{PrivacyDeadlineReminders, TaggedExpiredRecordRetention, DatabaseTenantFinalization}`; parancsok `ft:privacy:remind-deadlines`, `ft:retention:anonymize-expired`, `ft:tenants:finalize` (naponta ütemezve); `Notifications\PrivacyDeadlineNotification`; bővítő migráció `2026_12_11_100000` (`core_privacy_request_reminders` tábla); `core_retention.request_reminder_days`; audit `privacy.retention.anonymized`, `tenant.finalized`; hu/en fordítás; `extend` törli az emlékeztető-jelölőket.
- Szerződésváltozás: additív (lásd a rendszerszintű bejegyzést).
- Kipróbálva: `tests/Feature/Privacy/RetentionExecutorTest.php`. Nincs kipróbálva: lásd a rendszerszintű bejegyzést.
- Következő: S10.
