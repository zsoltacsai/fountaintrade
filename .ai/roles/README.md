# Ügynökszerepkör-ellenőrzőlisták (`.ai/roles/`)

Ez a mappa a FountainTrade 2.0 fejlesztéséhez, biztonsági és minőségi ellenőrzéséhez (review), valamint a 2. szakasz design- és website-feladataihoz testreszabott szerepkör-ellenőrzőlistákat tartalmazza.

## Elsőbbség és kötelező projektszabályok

Ezek a fájlok **kiegészítő szakmai ellenőrzőlisták**. Egyik szerepkörfájl sem írja felül a projekt kötelező szabályait; **ütközés esetén a rangsor mindig az alábbi:**

1. [`AGENTS.md`](../../AGENTS.md) és az érintett modul `modules/<Modul>/AGENTS.md` fájlja
2. [`docs/definition-of-done.md`](../../docs/definition-of-done.md) (DoD)
3. [`.ai/skills/ft-*`](../skills/) projekt-skillek (és a Laravel Boost irányelvei)
4. `.ai/roles/*.md` szerepkör-ellenőrzőlisták

Minden szerepkörre vonatkozó alapelvek:
- **Stack:** PHP 8.5 (`declare(strict_types=1)`), Laravel 13, Vue 3 + Inertia 3 + Vite+ + Tailwind, MariaDB 12.3 LTS, Redis (`phpredis`), RustFS/S3, php-fpm + nginx, Docker (`docker compose run --rm ci` és `test`).
- **Kódhigiénia:** új kódban nincs magyarázó megjegyzés (csak PHPDoc típusjelölés); commitban és PR-leírásban nincs AI-hivatkozás vagy `Co-Authored-By`.
- **Bizonyíték:** ami nincs kipróbálva, arról nem állítjuk, hogy működik (DoD P1, P12).

## Szerepkörök mutatója

### Fejlesztés & Architektúra

| Fájl | Forrás (`agency-agents`) | Kapcsolódó `ft-*` skillek |
|---|---|---|
| [`backend-architect.md`](backend-architect.md) | `engineering/engineering-backend-architect.md` | `ft-module-boundaries`, `ft-module-scaffold`, `ft-tenancy`, `ft-migrations`, `ft-feature-flags` |
| [`database-reliability.md`](database-reliability.md) | `engineering/engineering-database-optimizer.md` + `engineering/engineering-database-reliability-engineer.md` | `ft-migrations`, `ft-tenancy` |
| [`frontend-developer.md`](frontend-developer.md) | `engineering/engineering-frontend-developer.md` | `ft-i18n`, `ft-permissions`, `ft-feature-flags`, `ft-security` |
| [`i18n-engineer.md`](i18n-engineer.md) | `engineering/engineering-i18n-engineer.md` | `ft-i18n` |
| [`identity-access.md`](identity-access.md) | `engineering/engineering-identity-access-engineer.md` | `ft-permissions`, `ft-tenancy`, `ft-security` |
| [`payments-billing.md`](payments-billing.md) | `engineering/engineering-payments-billing-engineer.md` | `ft-security`, `ft-tenancy`, `ft-testing` |
| [`pdf-engine.md`](pdf-engine.md) | `engineering/engineering-pdf-engine-architect.md` | `ft-security`, `ft-i18n`, `ft-testing` |
| [`ai-engineer.md`](ai-engineer.md) | `engineering/engineering-ai-engineer.md` | `ft-security`, `ft-tenancy`, `ft-feature-flags` |

### Biztonság & QA

| Fájl | Forrás (`agency-agents`) | Kapcsolódó `ft-*` skillek |
|---|---|---|
| [`appsec-ai-auditor.md`](appsec-ai-auditor.md) | `security/security-ai-generated-code-auditor.md` + `security/security-appsec-engineer.md` | `ft-security`, `ft-tenancy`, `ft-permissions`, `ft-testing` |
| [`secrets-credential.md`](secrets-credential.md) | `security/security-secrets-credential-engineer.md` | `ft-security` |
| [`data-privacy-gdpr.md`](data-privacy-gdpr.md) | `specialized/data-privacy-officer.md` + `security/security-compliance-auditor.md` | `ft-security`, `ft-tenancy` |
| [`reality-checker-qa.md`](reality-checker-qa.md) | `testing/testing-reality-checker.md` + `testing/testing-evidence-collector.md` | `ft-testing`, `ft-security` |
| [`performance-benchmarker.md`](performance-benchmarker.md) | `testing/testing-performance-benchmarker.md` | `ft-testing` |

### Design & Website (2. szakasz)

| Fájl | Forrás (`agency-agents`) | Kapcsolódó `ft-*` skillek |
|---|---|---|
| [`ui-finish-gate.md`](ui-finish-gate.md) | `design/design-ui-designer.md` + `design/design-ux-architect.md` + `design/design-ui-finish-gate-reviewer.md` | `ft-i18n`, `ft-permissions`, `ft-feature-flags` |
| [`seo-content.md`](seo-content.md) | `marketing/marketing-seo-specialist.md` + `marketing/marketing-content-creator.md` | `ft-i18n` |

## Forrás és licenc

A szerepkörök kiinduló anyaga a [`msitarzewski/agency-agents`](https://github.com/msitarzewski/agency-agents) tárból származik (MIT licenc), a FountainTrade 2.0 technológiai és minőségi szabályaira átdolgozva.

```text
MIT License

Copyright (c) 2025 AgentLand Contributors

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
```
