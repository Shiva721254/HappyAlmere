# HappyAlmere project status

## Release-gate groundwork, STRATO PHP edition (7 December 2026)

Groundwork only: no production gate passes from this. Each gate still needs the people named below.

| Gate | Done by engineering | Still needs |
|---|---|---|
| G10 Recovery | Full-table backup with completion marker; backup -> restore -> checksum compare in CI; monthly restore drill script | Owner runs the first real backup and restore drill, records time in the runbook |
| G13 Accessibility | axe-core WCAG 2.2 A/AA on 23 pages + keyboard checks in CI (all pass); label fix | Manual keyboard / screen-reader checks M1-M9 (`docs/compliance/strato-php-accessibility-check.md`) |
| G14 Operations | Runbook with monitoring, restore and incident playbooks (`docs/operations/RUNBOOK-STRATO-PHP.md`) | Named responders, uptime monitor switched on, one rehearsal |
| G06 Security | Engineering final 11 Dec 2026: S2 session time-outs, S3 keyed IP hash, S4 security.txt fixed and tested (`docs/security/strato-php-security-self-check.md`) | Owner decisions D1 (admin MFA), D2, D3; independent penetration test S5 |
| G07 Privacy | Engineering final 11 Dec 2026: P1 invoices kept, P3 automatic clean-up, P6 hints fixed; P2 privacy page built (`docs/privacy/strato-php-privacy-draft.md`) | Retention decided and built 28 Dec 2026. Owner: D3 adviser, D4 processing agreements, D6 log check, D7 DPIA |

## Acceptance remediation of `main` @ `f9077d1` (7 December 2026)

**Reviewed baseline:** `main` = `f9077d114e09cffe78d5b177c9f993adfbbd2354` (merge of PR #77, also tagged `strato-shared-v1.9.1`). An independent read-only acceptance review on 7 December 2026 returned **project acceptance FAIL** and **production readiness FAIL** (findings F1 to F10). Remediation branch: `fix/acceptance-review-f9077d1` (pull request into `main`, not merged; merge and release stay with the owner).

### STRATO PHP edition PRs merged after the 2 December snapshot (previously unrecorded)

All twelve PRs changed only `strato-php/` and documentation, and were merged with **0 reviews** and without any CI job that executed PHP. They are recorded here so the records describe `f9077d1`.

| PR | Merge commit | Scope |
|---|---|---|
| [PR #66](https://github.com/Shiva721254/HappyAlmere/pull/66) | `2608330` | Add STRATO shared-hosting PHP 8 + MySQL/MariaDB edition (R1-R3) |
| [PR #67](https://github.com/Shiva721254/HappyAlmere/pull/67) | `997d546` | Phase 1 SEO & Ops Polish: canonical URLs, www 301, Schema.org Microdata, STRATO backup/deploy |
| [PR #68](https://github.com/Shiva721254/HappyAlmere/pull/68) | `d1a299b` | Admin Listing Manager (/admin/plekken), 60 curated Almere spots |
| [PR #69](https://github.com/Shiva721254/HappyAlmere/pull/69) | `1be49b9` | Bilingual NL/EN architecture for happyalmere.nl and happyalmere.com (hreflang) |
| [PR #70](https://github.com/Shiva721254/HappyAlmere/pull/70) | `664030c` | Bilingual events calendar (/agenda, /events) with auto-expiry and admin CMS |
| [PR #71](https://github.com/Shiva721254/HappyAlmere/pull/71) | `681ab53` | Cookieless insights and bilingual district SEO hubs |
| [PR #72](https://github.com/Shiva721254/HappyAlmere/pull/72) | `3c9d57d` | R4 verified business owner insights, 100 bilingual Almere spots |
| [PR #73](https://github.com/Shiva721254/HappyAlmere/pull/73) | `e10c01d` | Utility pack: verified addresses, OSM directions, practical badges, anonymous quick tips |
| [PR #74](https://github.com/Shiva721254/HappyAlmere/pull/74) | `fdaa211` | R4 local partner tiers and billing ledger (manual invoice; Mollie webhook only) |
| [PR #75](https://github.com/Shiva721254/HappyAlmere/pull/75) | `4046696` | Bilingual SEO guides and entry_tags collections |
| [PR #76](https://github.com/Shiva721254/HappyAlmere/pull/76) | `24e67d3` | R5 multi-city core, read-only public JSON API v1, PWA manifest |
| [PR #77](https://github.com/Shiva721254/HappyAlmere/pull/77) | `f9077d1` | Typo-tolerant fuzzy search fallback, English polish |

### Owner decision on unaccepted additions (7 December 2026)

- **R5 read-only public JSON API v1 (`/api/v1/*`): ACCEPTED** by the owner.
- **R4 partner billing: NOT ACCEPTED, stays pending.** It remains a manual-invoice flow; no code creates Mollie payments, so automatic iDEAL activation is not functional. It needs a separate owner acceptance once payment creation exists (ROADMAP HA-008 rule: "no provider enrollment or billing now").

### R4 Mollie partner billing (7 December 2026, branch `feature/mollie-partner-billing`)

On the owner's instruction (7 Dec 2026), partner orders can now be paid online through Mollie when `mollie_api_key` is configured; without a key they stay manual invoices as before.

- Request → Mollie payment for the VAT-inclusive amount (`vat_rate_percent`, default 21; catalogue prices stay excl. VAT) → 303 to Mollie checkout.
- `/webhooks/mollie` trusts only the payment id, fetches the payment with our key and activates only an open order whose amount, currency and order id match; repeated webhooks are idempotent; cancelled orders are never activated.
- `/portal` shows "Nu betalen" for open orders (re-uses an open payment, replaces expired ones; other users get 404).
- New SQL `sql/12_mollie_partner_payments.sql` (`amount_gross_cents`, unique `provider_payment_id`).
- Tests: `verify-mollie-billing.ps1` 27/27 against a local Mollie API test double (`compose.mollie-test.yaml`), main harness 217/217; both in CI job `verify-strato-php`.
- **Still the owner's:** Mollie account and API keys, one real test-mode payment on the live host, then acceptance of PHP-R4-03. VAT treatment (21% on top of the listed prices) should be confirmed with the bookkeeper.

### Findings fixed on the remediation branch

| ID | Severity | Fix on `fix/acceptance-review-f9077d1` | Regression evidence |
|---|---|---|---|
| F1 | High | **PHP:** `happy_current_user()` reloads `id`, `email`, `role` and the password-hash fingerprint from `users` on every authenticated request; a missing row or changed password ends the session (`app/bootstrap.php`). **.NET:** cookie `OnValidatePrincipal` runs `PortalPrincipalValidator` on every request: deleted account or changed security stamp signs out, otherwise the principal (roles) is rebuilt from the store (`Portal/PortalPrincipalValidator.cs`, `Program.cs`). | PHP: 7 new assertions in `verify-strato-php.ps1` section 7 (demoted admin gets 403, password change signs out other sessions, deleted account's other session is signed out). .NET: 3 new tests in `R3BusinessPortalTests` (demoted admin, deleted account, password change). All fail on `f9077d1` and pass on the branch. |
| F2/F9 | High / Low | New CI job `verify-strato-php` in `.github/workflows/strato-php.yml` (Ubuntu 24.04, no path filter; `build.yml` is protected by the identity recovery gate): disposable Apache + PHP 8.3 + MariaDB 11.4, `php -l` on every file, full end-to-end harness. `verify-strato-php.ps1` and `Start-StratoPhpPreview.ps1` now run on Linux (`curl` vs `curl.exe`, `/dev/null` vs `NUL`, portable paths and temp dir). | Making the job a **required** check is a branch-protection setting for the owner (not changed here). |
| F4 | Medium | The front-controller catch-all now writes `[happyalmere][correlation-id] METHOD path: ExceptionClass: message at file:line` to the PHP error log, with no request body, e-mail or session data. | Verified locally by stopping MariaDB: HTTP 500 page plus one log line `PDOException ... getaddrinfo for mariadb failed`. |
| F5 | Medium | `/portal/partner` refuses (HTTP 403) an order for a listing the requester is not the verified owner of; `repo_admin_activate_partner_order()` re-checks ownership before activation (also covers older orders and the Mollie webhook path). | 2 new assertions: foreign-listing order returns 403 and no `partner_orders` row is stored. |

PR #78 was merged into `main` as `1fd63d6` on 7 Dec 2026 with green CI (`verify` 227/227 .NET tests, `verify-strato-php` 213/213). `verify-strato-php` is now a required status check on `main` next to `verify`.

Low-risk hardening on branch `fix/review-low-findings-f6-f8` (7 Dec 2026): F6 `X-Forwarded-Proto` is trusted only with `trust_forwarded_proto` set; F7 the bootstrap admin is only created, never re-promoted; F8 tip tokens use a dedicated `app_secret` (min. 32 chars; tip form hidden without it). Harness 217/217 locally; each new check fails on `1fd63d6`. **Deploy note:** add `app_secret` to the live `config.local.php`, or the tip form disappears. Production gates G01 to G15 and deferrals DEF-01 to DEF-08 are unchanged.

### Verification on the remediation branch (local, 7 December 2026)

- `pwsh scripts/Start-StratoPhpPreview.ps1` then `pwsh strato-php/tests/verify-strato-php.ps1` on Linux: **213/213 PASS** (203 existing + 10 new). Against unchanged `f9077d1` application code the new assertions fail.
- .NET Debug and Release build: 0 warnings, 0 errors. `R2AccountsPortalTests` + `R3BusinessPortalTests`: **17/17 PASS** (3 new).
- `python3 scripts/verify-source.py`: PASS.
- **Not run locally:** the PostgreSQL-backed .NET tests (no TLS PostgreSQL in the sandbox). The full suite (CI `verify`) and the new `verify-strato-php` job run on the pull request; their results are the evidence for the containing commit.
- Current data figures: the PHP seed serves 100 curated Almere spots (`100 plekken` on the home page); the 34-spot and 37-check figures below are historical.

## R1 + R2 + R3 Complete — STRATO Launch-Ready Snapshot (2 December 2026)

**Current `main` HEAD prior to this sync:** `407131b` (tags: `r1-rc1` @ `a38107d`, `r1-rc2` @ `9d366ce`, `r1-rc3` @ `cbdf588`, `r2-r3-rc1` @ `99d84db`, `r2-r3-rc2` @ `407131b`; protected `develop` preserved untouched at `c2964eeff4232dd1f925c63af06f8c97c751b161`). All R1 public guide, R2 user accounts & saved favorites, R3 business self-service portal & admin moderation, and STRATO SEO/deployment milestones have merged cleanly into `main` with 4/4 green CI (`V0.1 foundation` + `R1 container build`):

| PR / Milestone | Merge Commit | Scope & Verified CI |
|---|---|---|
| [PR #62](https://github.com/Shiva721254/HappyAlmere/pull/62) — `r1-rc3` Final Polish | `cbdf588` | 3-way filter preservation (`q` + `category` + `district`), Dutch OpenGraph metadata, expanded 34 curated Almere venues across every stadsdeel (including `Almere Poort` & `Almere Oosterwold`), release docs sync. All 4 CI runs passed ([46797355491](https://github.com/Shiva721254/HappyAlmere/actions/runs/46797355491), [46797406648](https://github.com/Shiva721254/HappyAlmere/actions/runs/46797406648), [46797355423](https://github.com/Shiva721254/HappyAlmere/actions/runs/46797355423), [46797406847](https://github.com/Shiva721254/HappyAlmere/actions/runs/46797406847)). |
| [PR #63](https://github.com/Shiva721254/HappyAlmere/pull/63) — R2 User Accounts, Sessions & Favorites | `47d5b7f` | Opt-in `AccountsPortal:Enabled` (default `false`), hardened `__Host-HappyAlmere.Auth` cookie, 12-char passphrase policy, 5-attempt lockout, `auth` rate limiter, zero-JS `/account/*` + favorites on `/ontdek/{slug}`, AVG/GDPR self-service delete, isolated `portal` schema (`PortalMigrations/InitialPortal`, `happy_portal_app` over `VerifyFull` TLS), `bootstrap-portal.sh`, `R2AccountsPortalTests`. All 4 CI runs passed ([46802304698](https://github.com/Shiva721254/HappyAlmere/actions/runs/46802304698), [46802550711](https://github.com/Shiva721254/HappyAlmere/actions/runs/46802550711), [46802304745](https://github.com/Shiva721254/HappyAlmere/actions/runs/46802304745), [46802550797](https://github.com/Shiva721254/HappyAlmere/actions/runs/46802550797)). |
| [PR #64](https://github.com/Shiva721254/HappyAlmere/pull/64) — R3 Business Portal & Admin Moderation (`r2-r3-rc1`) | `99d84db` | Business self-service portal (`/portal`, `/portal/aanmelden`, `/portal/claim/{slug}`) with IDOR protection, Admin moderation queue (`/admin/moderatie`, `Role=Admin` only) + audit trail, least-privilege live catalog publication (`happy_catalog_moderator`), `R3BusinessPortalTests`. All 4 CI runs passed ([46805111552](https://github.com/Shiva721254/HappyAlmere/actions/runs/46805111552), [46805155253](https://github.com/Shiva721254/HappyAlmere/actions/runs/46805155253), [46805111558](https://github.com/Shiva721254/HappyAlmere/actions/runs/46805111558), [46805155213](https://github.com/Shiva721254/HappyAlmere/actions/runs/46805155213)). |
| [PR #65](https://github.com/Shiva721254/HappyAlmere/pull/65) — STRATO SEO, Sitemap & Compose Polish (`r2-r3-rc2`) | `407131b` | Fail-closed `Seo:AllowIndexing` toggle, dynamic `/sitemap.xml` & `/robots.txt`, opt-in R2/R3/SEO hooks in `compose.prod.yaml`, `R1StratoSeoReadinessTests`. All 4 CI runs passed ([46814417529](https://github.com/Shiva721254/HappyAlmere/actions/runs/46814417529), [46814666188](https://github.com/Shiva721254/HappyAlmere/actions/runs/46814666188), [46814417418](https://github.com/Shiva721254/HappyAlmere/actions/runs/46814417418), [46814666129](https://github.com/Shiva721254/HappyAlmere/actions/runs/46814666129)). |
| `feature/strato-php-edition` — STRATO Shared Hosting Edition | Pending PR | Zero-dependency PHP 8 + MySQL/MariaDB edition (`strato-php/`) with 1:1 R1/R2/R3 parity, 34 Almere spots, Dutch stem search, `.htaccess` security hardening, local Apache 2.4 + PHP 8.3 + MariaDB 11.4 Docker harness (`scripts/Start-StratoPhpPreview.ps1`) and 37/37 passing end-to-end assertions (`strato-php/tests/verify-strato-php.ps1`). |

**Remaining step:** Upload `strato-php/public_html/` to STRATO normal shared hosting (`PowerWeb Advanced`) for **`https://happyalmere.nl`**, import `strato-php/sql/01_schema_and_seed_almere.sql` in STRATO phpMyAdmin, and flip `'allow_indexing' => true` when ready for Google Search. Historical snapshots below remain preserved verbatim.

## R1-rc3 Local Website Complete — Pre-Hosting Snapshot (2 December 2026)

**Current `main` HEAD prior to this sync:** `52fe700` (with protected `develop` preserved untouched at `c2964eeff4232dd1f925c63af06f8c97c751b161`). All R1 application, search, discovery, trust/legal, visual polish, and local Docker verification milestones have been merged cleanly into `main` with green CI (`V0.1 foundation` + `R1 container build`):

| PR / Milestone | Merge Commit | Scope & Verified CI |
|---|---|---|
| [PR #55](https://github.com/Shiva721254/HappyAlmere/pull/55) — `r1-rc1` Docs Sync | `672e392` | Synced `PROJECT_STATUS.md`, `HANDOVER.md`, `CHANGELOG.md` onto `integration/ha-001-v02`. CI [45228484709](https://github.com/Shiva721254/HappyAlmere/actions/runs/45228484709) & [45228472440](https://github.com/Shiva721254/HappyAlmere/actions/runs/45228472440) passed. |
| [PR #56](https://github.com/Shiva721254/HappyAlmere/pull/56) — Local Docker CI | `7b77bf6` | Added 1-command local Docker CI runner `scripts/Run-LocalCi.ps1` and `docs/deployment/local-docker-ci.md`. CI [45232887118](https://github.com/Shiva721254/HappyAlmere/actions/runs/45232887118) & [45232876233](https://github.com/Shiva721254/HappyAlmere/actions/runs/45232876233) passed. |
| [PR #3](https://github.com/Shiva721254/HappyAlmere/pull/3) — Release Gate `r1-rc1` → `main` | `a38107d` | Promoted verified `integration/ha-001-v02` into protected `main` (tagged `r1-rc1`). CI [45235273824](https://github.com/Shiva721254/HappyAlmere/actions/runs/45235273824), [45235273784](https://github.com/Shiva721254/HappyAlmere/actions/runs/45235273784), [45235266134](https://github.com/Shiva721254/HappyAlmere/actions/runs/45235266134) passed. |
| [PR #57](https://github.com/Shiva721254/HappyAlmere/pull/57) — Local Preview & Almere Seed | `d3bf063` | Added isolated loopback preview (`scripts/Start-LocalPreview.ps1`, `compose.preview.yaml` on `127.0.0.1:8088`) and opt-in curated Almere seed (`infrastructure/deploy/seed-almere-r1-draft.sql`). CI [45260940099](https://github.com/Shiva721254/HappyAlmere/actions/runs/45260940099) & [45260925517](https://github.com/Shiva721254/HappyAlmere/actions/runs/45260925517) passed. |
| [PR #58](https://github.com/Shiva721254/HappyAlmere/pull/58) — R1 Discovery Completion (`r1-rc2`) | `9d366ce` | Added `/ontdek/{slug}` detail pages with related venues, dynamic Almere stadsdeel filter (`/?district=...`), and live Dutch FTS relevance ranking on `/` (tagged `r1-rc2`). All 4 CI runs passed ([45273780996](https://github.com/Shiva721254/HappyAlmere/actions/runs/45273780996), [45273761400](https://github.com/Shiva721254/HappyAlmere/actions/runs/45273761400), [45273780955](https://github.com/Shiva721254/HappyAlmere/actions/runs/45273780955), [45273761313](https://github.com/Shiva721254/HappyAlmere/actions/runs/45273761313)). |
| [PR #59](https://github.com/Shiva721254/HappyAlmere/pull/59) — R1 Trust Pages, Over, Favicon & 404 | `4e80dab` | Added `/Home/Over` (`/over`), complete AVG/GDPR `Privacy.cshtml` + `#correctie` takedown channel (`info@happyalmere.nl`), `Business.cshtml` FAQ, branded Dutch `404` page, SVG favicon (`/favicon.svg`), detail-page correction link, and `R1PolishTrustTests`. All 4 CI runs passed ([45291647509](https://github.com/Shiva721254/HappyAlmere/actions/runs/45291647509), [45291724717](https://github.com/Shiva721254/HappyAlmere/actions/runs/45291724717), [45291647612](https://github.com/Shiva721254/HappyAlmere/actions/runs/45291647612), [45291724731](https://github.com/Shiva721254/HappyAlmere/actions/runs/45291724731)). |
| [PR #60](https://github.com/Shiva721254/HappyAlmere/pull/60) — Visual & Content Polish | `649b8ba` | Added per-category header palettes, strictly allowlisted official website buttons on `/ontdek/{slug}` (`DiscoveryPresentation`), hero quick-search chips, enriched Almere copy, and `R1VisualContentPolishTests`. All 4 CI runs passed ([45296422489](https://github.com/Shiva721254/HappyAlmere/actions/runs/45296422489), [45296561385](https://github.com/Shiva721254/HappyAlmere/actions/runs/45296561385), [45296422657](https://github.com/Shiva721254/HappyAlmere/actions/runs/45296422657), [45296561488](https://github.com/Shiva721254/HappyAlmere/actions/runs/45296561488)). |
| [PR #61](https://github.com/Shiva721254/HappyAlmere/pull/61) — Warm Cards & 15 Context SVG Icons | `52fe700` | Added 15 context-matched inline vector SVG venue icons (`_VenueIcon.cshtml`), warmer sunlit card palette with frosted medallions, and UTF-8 `docker cp` SQL loading in `Start-LocalPreview.ps1`. All 4 CI runs passed ([46792038504](https://github.com/Shiva721254/HappyAlmere/actions/runs/46792038504), [46792087717](https://github.com/Shiva721254/HappyAlmere/actions/runs/46792087717), [46792038660](https://github.com/Shiva721254/HappyAlmere/actions/runs/46792038660), [46792087826](https://github.com/Shiva721254/HappyAlmere/actions/runs/46792087826)). |

**Remaining steps before live public launch:**
- Live EU staging VPS deployment (`HA-009`: STRATO `happyalmere.nl` DNS + DigitalOcean Amsterdam `AMS3` Droplet), off-box backup/restore drill, and production release gates (`G01–G15` / `DEF-01–08`).
- Real-world Almere resident/entrepreneur feedback (`R01–R03`, Issue #47) and final owner approval before flipping `noindex, nofollow` to public indexing. Historical snapshots below remain preserved verbatim.

## R1-rc1 Engineering Complete — Pre-Main Release Snapshot (23 November 2026)

**Current accepted development integration (`integration/ha-001-v02`): `f1e00fe05e91079bf27893541925824012dcca1a`.** Protected `main` (`0e7739d3f72f08b095c3316e6680053ae99915f6`) and `develop` (`c2964eeff4232dd1f925c63af06f8c97c751b161`) remain preserved and untouched pending separate owner release-gate approval on [PR #3](https://github.com/Shiva721254/HappyAlmere/pull/3). All **8** core R1 engineering PRs have merged cleanly into `integration/ha-001-v02` with green Push + PR CI (`V0.1 foundation` + `R1 container build`):

| PR / Milestone | Merge Commit | Scope & Verified CI |
|---|---|---|
| [PR #48](https://github.com/Shiva721254/HappyAlmere/pull/48) — `HA-006-A` Multi-City Context | `30d0f3918f621019dfb7f5bad6bcc9dc6a168b9f` | Exact 16 paths (`feature/ha-006-a` @ `804c300`): immutable `ICityContext`, single-query `PostgresCityResolver`, `CityContextMiddleware`, isolated disabled & enabled multi-city recovery/HTTP suites. Push CI [44996664830](https://github.com/Shiva721254/HappyAlmere/actions/runs/44996664830) & PR CI [44997497174](https://github.com/Shiva721254/HappyAlmere/actions/runs/44997497174) passed. |
| [PR #46](https://github.com/Shiva721254/HappyAlmere/pull/46) — `HA-010-A` Assurance Docs | `ed45b92f1d1b124e39790b54d28155737f18c572` | 24 create-only security, privacy, DPIA, compliance & release-governance Markdown documents (`docs/ha-010-a`). PR CI [45026977662](https://github.com/Shiva721254/HappyAlmere/actions/runs/45026977662) & Push CI [45026973217](https://github.com/Shiva721254/HappyAlmere/actions/runs/45026973217) passed. |
| [PR #49](https://github.com/Shiva721254/HappyAlmere/pull/49) — `R1 UX-I01` Mobile-First Razor UI | `64adb9fdbb381933fe80e7860a82ba5ae5234900` | Exact 4 presentation files (`_Layout.cshtml`, `Index.cshtml`, `_DiscoveryCard.cshtml`, `site.css`). Push CI [45028931677](https://github.com/Shiva721254/HappyAlmere/actions/runs/45028931677) & PR CI [45028935587](https://github.com/Shiva721254/HappyAlmere/actions/runs/45028935587) passed all 242 tests + Playwright 320–1920px checks. |
| [PR #50](https://github.com/Shiva721254/HappyAlmere/pull/50) — Status & Handover Sync | `eaa6d3322dcdaf94a866eefd57f0a94447271932` | Synced `PROJECT_STATUS.md` and `HANDOVER.md`. Push CI [45031140722](https://github.com/Shiva721254/HappyAlmere/actions/runs/45031140722) & PR CI [45031146572](https://github.com/Shiva721254/HappyAlmere/actions/runs/45031146572) passed. |
| [PR #51](https://github.com/Shiva721254/HappyAlmere/pull/51) — `HA-009` Deploy Stack & Proxy Policy | `a72657dd3308b9027e97318d9b0c5b7ff69218c4` | Opt-in fail-closed `TrustedProxyConfiguration` (default `false`, never trusts `X-Forwarded-Host`), 8 `TrustedProxyTests`, non-root `.NET 10` `Dockerfile`, `compose.prod.yaml`, `Caddyfile`, `postgres-start.sh`, `backup-offbox.sh`, `docs/deployment/r1-vps-deployment.md`. Push CI [45032621952](https://github.com/Shiva721254/HappyAlmere/actions/runs/45032621952) & PR CI [45032626505](https://github.com/Shiva721254/HappyAlmere/actions/runs/45032626505) passed. |
| [PR #52](https://github.com/Shiva721254/HappyAlmere/pull/52) — R1 Launch Readiness | `1ebdbd9fde5b3e974af35690708fa2149cc842ea` | Opt-in live-domain allowlist (`CityResolution:AllowLiveDomains=false` default), `GET /healthz`, 12 `R1LaunchReadinessTests`, `.github/workflows/container-build.yml` (live container `/healthz` + bad-host `400` smoke test). All 4 CI runs passed ([45035331712](https://github.com/Shiva721254/HappyAlmere/actions/runs/45035331712), [45035338288](https://github.com/Shiva721254/HappyAlmere/actions/runs/45035338288), [45035338209](https://github.com/Shiva721254/HappyAlmere/actions/runs/45035338209), [45035331714](https://github.com/Shiva721254/HappyAlmere/actions/runs/45035331714)). |
| [PR #53](https://github.com/Shiva721254/HappyAlmere/pull/53) — R1 Deploy Dry-Run Hardening | `1def0b1b05a796ccfe05ca6692042f02a0ea34d2` | Verified by end-to-end 3-container dry-run (Caddy HTTPS → non-root `web` → PostgreSQL 18 `VerifyFull` TLS + `happy_backup` dump/restore): root `.dockerignore`, `bootstrap-db.sh`, `10.89.0.0/26` subnet, `web-keys` DataProtection volume, `ASPNETCORE_HTTP_PORTS=8080`. All 4 CI runs passed ([45084460028](https://github.com/Shiva721254/HappyAlmere/actions/runs/45084460028), [45084455574](https://github.com/Shiva721254/HappyAlmere/actions/runs/45084455574), [45084459989](https://github.com/Shiva721254/HappyAlmere/actions/runs/45084459989), [45084455550](https://github.com/Shiva721254/HappyAlmere/actions/runs/45084455550)). |
| [PR #54](https://github.com/Shiva721254/HappyAlmere/pull/54) — `HA-005-A` Dutch Full-Text Search | `f1e00fe05e91079bf27893541925824012dcca1a` | PostgreSQL 18 `20261123113902_DutchFullTextSearch` migration: weighted A/B/C stored `search_vector` column + GIN index `ix_discovery_entries_search_vector`, DoS-safe `plainto_tsquery('dutch', ...)` ranked search + compound-word `ILIKE` fallback, `FullTextSearchTests`, FTS fault/rollback rehearsal, `docs/phases/HA-005-A.md`. All CI runs passed ([45194575932](https://github.com/Shiva721254/HappyAlmere/actions/runs/45194575932), [45194576025](https://github.com/Shiva721254/HappyAlmere/actions/runs/45194576025), [45194565274](https://github.com/Shiva721254/HappyAlmere/actions/runs/45194565274), 280/280 enabled tests). |

**Remaining non-engineering R1 gates (separate from `main` merge):**
- Real Almere resident (`R01`), entrepreneur (`R02`), and 30-listing editorial quality (`R03`) validation (Issue #47).
- Live EU staging VPS procurement/provisioning (`HA-009`: Student Pack DigitalOcean Amsterdam / Azure West Europe, or Hetzner `CX23` / STRATO `VC 2-4`), live DNS, off-box backup/restore drill, and production release gates `G01–G15` / `DEF-01–08`.
- No real customer data or production deployment is active yet. Historical snapshots below remain preserved verbatim.

## R1 Foundation & UX Integration Snapshot (22 November 2026)

**Current accepted development integration (`integration/ha-001-v02`): `64adb9fdbb381933fe80e7860a82ba5ae5234900`.** Protected `main` (`0e7739d3f72f08b095c3316e6680053ae99915f6`) and `develop` (`c2964eeff4232dd1f925c63af06f8c97c751b161`) remain preserved and untouched. Three owner-approved PRs merged cleanly into `integration/ha-001-v02` on 22 November 2026 with green Push + PR CI:

| PR / Milestone | Merge Commit | Scope & Verified CI |
|---|---|---|
| [PR #48](https://github.com/Shiva721254/HappyAlmere/pull/48) — `HA-006-A` Multi-City Context | `30d0f3918f621019dfb7f5bad6bcc9dc6a168b9f` | Exact 16 paths (`feature/ha-006-a` @ `804c300`): immutable `ICityContext`, single-query `PostgresCityResolver`, `CityContextMiddleware`, isolated disabled & enabled multi-city recovery/HTTP suites. Push CI [44996664830](https://github.com/Shiva721254/HappyAlmere/actions/runs/44996664830) (attempt 2, `10m 32s`) & PR CI [44997497174](https://github.com/Shiva721254/HappyAlmere/actions/runs/44997497174) (`10m 10s`) passed; artifacts `14755327182` & `14744049839` verified. |
| [PR #46](https://github.com/Shiva721254/HappyAlmere/pull/46) — `HA-010-A` Assurance Docs | `ed45b92f1d1b124e39790b54d28155737f18c572` | 24 create-only security, privacy, DPIA, compliance & release-governance Markdown documents (`docs/ha-010-a`, updated cleanly onto `30d0f39`). Fresh PR CI [45026977662](https://github.com/Shiva721254/HappyAlmere/actions/runs/45026977662) (`9m 54s`) & Push CI [45026973217](https://github.com/Shiva721254/HappyAlmere/actions/runs/45026973217) (`16m 50s`) passed. Documentary foundation only; does not grant production release. |
| [PR #49](https://github.com/Shiva721254/HappyAlmere/pull/49) — `R1 UX-I01` Mobile-First Razor UI | `64adb9fdbb381933fe80e7860a82ba5ae5234900` | Exact 4 presentation files (`feature/ha-ux-i01` @ `e8e53b0`): `_Layout.cshtml`, `Index.cshtml`, `_DiscoveryCard.cshtml`, `site.css`. Zero backend/migration/test changes. Push CI [45028931677](https://github.com/Shiva721254/HappyAlmere/actions/runs/45028931677) (`16m 49s`) & PR CI [45028935587](https://github.com/Shiva721254/HappyAlmere/actions/runs/45028935587) (`16m 44s`) passed all 242 .NET tests and all Playwright 320–1920px responsive, security & rate checks. |

**Next R1 tracks:** `HA-009` hosting & staging deployment readiness (STRATO VPS vs. EU cloud + trusted-proxy `ForwardedHeaders` policy + independent off-box backup/restore), Almere market validation (`R01–R03` from Issue #47), and conditional `HA-005-A` Search if warranted by real pilot scale. Deeper tracks (`HA-003-B..E`, `HA-004`, `HA-007`, `HA-008`) remain deferred pending R1 demand validation. All `DEF-01–08` obligations remain active; no production deployment or customer-data processing is authorized yet. Historical snapshots below remain preserved verbatim.

## HA-003-A-ARCH-R01 - current remediation (20 November 2026)

**Latest verified implementation: 3714b59d3a9e6af0074072789d57b5ffafb8be1c.** Fresh push44715760735 and PR44715769012 both passed105 disabled /238 enabled tests, recovery, browser/security and dependency checks. Authority-query p95 max7.1313ms <25ms; discovery budgets unchanged and met. Both34-entry original archives were downloaded/content-inspected; all21 PNGs match the visually reviewed reference. HANDOVER.md contains exact metrics, commands, hashes, expiry and retained failed attempts. Subsequent documentation-head CI/submission is identified in Issue#34/PR#32; independent G08/G10 confirmation, G11 owner acceptance and G12 merge are not self-approved. This supersedes progress snapshots below.


This section supersedes prior candidate-status statements below; historical evidence remains historical. Owner decisions D01-D08 and bounded G05-G09 authority are recorded in [Issue #34](https://github.com/Shiva721254/HappyAlmere/issues/34#issuecomment-7025018945). The owner-approved post-download evidence clarification and successful G05 preflight are recorded in [comment 7035023769](https://github.com/Shiva721254/HappyAlmere/issues/34#issuecomment-7035023769).

Branch `feature/ha-003-a`, draft PR #32; exact start `c5b61a362fd35522718401e558961e12d1b24bab`, accepted base `216df25c5656a979fcf67dfe3a16d07d7d66f154`. Exactly thirteen existing paths are authorized; no new tracked files, migrations, dependencies or workflow edits. No merge, public authentication, production data or next milestone. Claude independently reviews G10; G11 owner acceptance and G12 merge authority remain separate.

G05 passed before source changes. G06 implementation is complete; checkpoint3714b59 passed both push/PR PostgreSQL, recovery, 105 disabled / 238 enabled tests, browser/security and overhead checks. Test-evidence follow-up3714b59 passed its own fresh isolated CI. Local Release has zero warnings/errors and non-PostgreSQL tests pass76/76. G08 independent confirmation and G09 final submission remain pending; G10-G12 are not approved. Earlier discovery p95 failure is retained in HANDOVER/risk register, not erased by subsequent success. DEF-01-08 remain unchanged.


## HA-003-A current execution update

Current branch `feature/ha-003-a`, exact accepted baseline `216df25c5656a979fcf67dfe3a16d07d7d66f154`. [IAM-G04 authorization](https://github.com/Shiva721254/HappyAlmere/issues/28#issuecomment-7023159754) and [approved #28 contract](https://github.com/Shiva721254/HappyAlmere/issues/28) supersede historical execution snapshots below only within the bounded persistence scope. [INT-G12 passed](https://github.com/Shiva721254/HappyAlmere/issues/27#issuecomment-7022990043); [IAM-G05 passed before implementation](https://github.com/Shiva721254/HappyAlmere/issues/28#issuecomment-7023218886).

IAM-A01–02 preflight complete; A03–07 entities/context/migration/roles/minimal DI implemented locally; A08–09 verification in progress; A10 draft PR/handover pending. Identity defaults off, with seven functional tables and separate context/history. Existing catalog/discovery source, migrations, original tests and performance thresholds are preserved. Exact authorized changes remain within the 34-path maximum. [Technical dictionary/runbook](docs/database/identity-foundation.md), [acceptance](ACCEPTANCE.md) and [handover](HANDOVER.md) own detailed evidence. Debug/Release builds pass with zero warnings/errors; 157 enabled .NET tests and all 105 original tests with Identity disabled pass (zero failures/skips). Eleven isolated database rehearsal checks, 42 responsive cases, 190 functional/security assertions and five rate assertions pass. NuGet/npm audits report no known vulnerabilities. Implementation head d4ec551 passed both push and PR CI; actual links/artifacts are in HANDOVER.md. Final documentation-head CI is reported in the GitHub submission ledger. Independent review remains outstanding.

Owner remains migration coordinator and final approval authority; ChatGPT performs independent HA-003-A-ARCH-01 review. No merge, deployment, public auth endpoints, real accounts, business features or later Identity phases. IAM-OPEN-01–10 and IAM-PRE-D01/D02 are approved as recorded in #28; future cryptographic/session/resource policies remain deferred. Final commit, draft PR and push/PR CI are recorded in the GitHub submission ledger after actual synchronization; no self-referential commit hash is fabricated. Historical content below remains intact.

Snapshot documented 19 November 2026. Canonical milestone/branch state; [acceptance](ACCEPTANCE.md) owns criterion dispositions and [HANDOVER](HANDOVER.md) owns execution synchronization. Do not infer approval from issue closure or green CI.

## State vocabulary

Proposed = design only. Authorized = explicit bounded owner permission. Implemented = source exists. Execution verified = actual results for a pinned commit. Independently reviewed = attributed reviewer decision with limits. Owner accepted = explicit scope/conditions approved. Integrated = verified merge/ancestry. Released = separate production authorization and deployment evidence. These states are not interchangeable.

## Milestones

| ID | Implementation / execution | Independent and owner disposition | Integration / release |
|---|---|---|---|
| HA-001 | Foundation/R01/R02 and closure delivered; historical Ubuntu/Windows checks passed | ARCH-03 and conditional owner approval satisfied in [closure](docs/reports/HA-001-CLOSE-final-report.md), original local synthetic scope | PR #2 merged to main 0e7739d; no production release |
| HA-002 | Catalog/discovery UUID foundation, roles, migrations/recovery and regressions verified at 6da4b25 | [ARCH-04](https://github.com/Shiva721254/HappyAlmere/issues/21); [owner accepted development scope and eight deferrals](https://github.com/Shiva721254/HappyAlmere/issues/21#issuecomment-7021312167) | PR #6 merged at 719dbcc; [INT-G11 passed](https://github.com/Shiva721254/HappyAlmere/issues/22#issuecomment-7022022047); private/production obligations partial |
| HA-003 | Identity design [#12](https://github.com/Shiva721254/HappyAlmere/issues/12) published; no identity implementation | No bounded implementation authorization | Unimplemented/unreleased; DEF-01 |
| HA-004 | Business design [#13](https://github.com/Shiva721254/HappyAlmere/issues/13) published | No bounded implementation authorization | Unimplemented/unreleased; DEF-02 |
| HA-005 | Search design [#15](https://github.com/Shiva721254/HappyAlmere/issues/15) published; existing discovery already works | New design capabilities not accepted merely by publication | No new search assignment; DEF-07 |
| HA-006 | Multi-city design [#16](https://github.com/Shiva721254/HappyAlmere/issues/16) published; existing catalog reused | No live activation authorization | DEF-03; current synthetic city scope retained |
| HA-007 | API/native design [#17](https://github.com/Shiva721254/HappyAlmere/issues/17) published | No bounded implementation authorization | No API/native release |
| HA-008 | Commerce design [#18](https://github.com/Shiva721254/HappyAlmere/issues/18) published | No bounded implementation authorization | No payment/subscription implementation or provider enrollment |
| HA-009 | Infrastructure design [#19](https://github.com/Shiva721254/HappyAlmere/issues/19) published; local/CI infrastructure exists | STRATO-first feasibility remains proposed work | No procurement/deploy; DEF-03–08 as applicable |
| HA-010 | Assurance design [#20](https://github.com/Shiva721254/HappyAlmere/issues/20) published | Cross-cutting mandatory gates, no production acceptance | No release; applicable DEF-04–08 remain |

HA-GOV-001 @871e7a3 is historical isolated documentation, not accepted from closed Issue #5. HA-GOV-R01 is authorized under [#23](https://github.com/Shiva721254/HappyAlmere/issues/23#issuecomment-7022146146); candidate submission/review is separate from governance acceptance and integration. INT-G12 remains outstanding. HA-MASTER-EXEC-01 remains proposed; no automatic next feature assignment.

## Verified refs and PRs at inventory

| Ref | Exact SHA | State |
|---|---|---|
| integration/ha-001-v02 | 719dbcc6f0d05f9d2f338f74b89cec8991a3aa6f | Accepted development integration, protected from this task's edits |
| feature/ha-002-a | 6da4b25e7a291e08b8fb0feab1b75ff22e55d0e0 | Accepted candidate preserved; PR #6 MERGED |
| docs/ha-gov-001 | 871e7a35c95b05b75b047fc1cc048f29e33b7cbc | PR #9 OPEN/DRAFT historical/conflicting; do not close automatically |
| main | 0e7739d3f72f08b095c3316e6680053ae99915f6 | Foundation; PR #3 OPEN/DRAFT expanded integration scope, separate main approval |
| develop | c2964eeff4232dd1f925c63af06f8c97c751b161 | Original PostgreSQL history; PR #1 OPEN, do not merge independently |
| docs/ha-gov-r01 | Descendant of exact 719dbcc; final containing SHA in Issue #23/draft PR | Only authorized documentation branch |

Integration parents: 62b1defdca00989bf363a39057f5558aae8ee3e3 and 6da4b25e7a291e08b8fb0feab1b75ff22e55d0e0; tree 7965cf8397c7ff5b9345da8333b5bc179424be4e equals accepted candidate. No reset/rewrite. Local original database is not accessed by this task; previous stopped/retained state is historical reporting, not a new inspection.

## Evidence and remaining gates

[ACCEPTANCE](ACCEPTANCE.md) distinguishes all 50 overlapping database criterion rows and twelve integration gates. Historical integrated push 44610653646 and PR 44610669585 passed 105 tests each; INT-G11's artifact and timing limitations are retained there. Fresh governance checks must run at this new candidate; final exact-head results belong in [Issue #23](https://github.com/Shiva721254/HappyAlmere/issues/23), not inferred from history.

Known issues and the eight owner-approved obligations remain in the [risk register](docs/security/security-risk-register.md). No production readiness/customer-data approval. Governance independent review, owner acceptance, separate integration authorization and post-integration verification remain mandatory. Microsoft/Azure/signing prerequisites are deferred to pre-release; STRATO-first does not prove hosting capability or authorize purchase.
