### 2026-12-07, Claude, S6 QA-javítás: az olvasatlan értesítések ablaka a policy-ban (`feat/data-protection-retention`)
- Készült: új `core.notifications_unread` szabály (365 nap, `core_retention.notification_unread_days`, a létrehozástól számítva); a `core.notifications` az olvasottakra szól (90 nap, az olvasástól). A policy (`earliestDeletion`) és az `ft:notifications:prune` ugyanazt a két konfigurációs kulcsot használja; az érték 0 az adott ablakot kikapcsolja (a policy ilyenkor `null`-t ad). Az index-igény a `docs/data-retention.md` „Nyitott pontok” alatt: `(read_at)` és `(read_at, created_at)` a nagy `core_notifications` táblához, online DDL-lel, külön szeletben.
- Szerződésváltozás: nincs (a szabálylista egy szabállyal bővült, a `RetentionPolicy` felület változatlan).
- Kipróbálva (Docker): lásd a PR-t (`RetentionPolicyTest`, `RetentionCleanupTest`). Nincs kipróbálva: teljes PHPStan/phpat és teljes tesztkészlet helyben (`CI Gate`).
- Következő: S4.
