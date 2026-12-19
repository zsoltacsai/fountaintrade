### 2026-12-19, Onboarding, Nyugta/blokk kapcsoló és első beállítás-varázsló: terv
- Készült: `docs/onboarding-plan.md` (csak dokumentáció, kód nem változott): a nyugta/blokk kapcsoló (POS, `pos_settings` új kulcs, alapból kikapcsolt = blokk, csak címke, a NAV-beküldést nem érinti) és az első beállítás-varázsló (Core `OnboardingStep` szerződés a modulok által címkézett lépésekkel, bérlő-szűrt állapot, `core.onboarding` flag, egyszeri felajánlás), hat szeletre bontva, tesztelési tervvel és hat tulajdonosi kérdéssel.
- Kipróbálva: semmi nem futott (dokumentáció).
- Nincs kipróbálva: a terv egyetlen állítása sincs kóddal igazolva; a lépések alapjául szolgáló meglévő részek (`TenantProfileService`, `DefaultCountrySettings`, `PosSettings`, Inventory `LocationDirectory`, Invoicing szolgáltató-beállítás) olvasással lettek ellenőrizve, nem futtatással.
- Következő: A1 szelet (kapcsoló és online megjelenés) az orchestrátor PR-jelzésére.
