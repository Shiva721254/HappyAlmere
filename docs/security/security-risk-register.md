# Current risk and known-issues disposition — HA-GOV-R01

## Acceptance review findings for `main` @ `f9077d1` (7 December 2026)

| ID | Severity | Finding | Disposition |
|---|---|---|---|
| F1 | High | Demoted or deleted admins kept admin rights in existing sessions (PHP and .NET) | Fixed (PR #78, merged `1fd63d6`); regression tests in both editions |
| F2 | High | Released PHP edition had no CI gate and no review | CI job added on `fix/acceptance-review-f9077d1`; required-check and approval settings pending owner |
| F3 | Medium | Records did not describe the reviewed revision | Records updated on `fix/acceptance-review-f9077d1` |
| F4 | Medium | PHP errors swallowed without a log | Fixed (PR #78, merged `1fd63d6`) |
| F5 | Medium | Partner orders accepted any listing; auto-activation is dead code | Ownership enforced on `fix/acceptance-review-f9077d1`; Mollie payment creation absent, so R4 billing stays pending (owner decision) |
| F6 | Low | `X-Forwarded-Proto` trusted from any client (PHP) | Fixed on `fix/review-low-findings-f6-f8`; harness check fails on `1fd63d6` and passes on the branch |
| F7 | Low | Bootstrap admin re-promoted on every request (PHP) | Fixed on `fix/review-low-findings-f6-f8`; harness check fails on `1fd63d6` and passes on the branch |
| F8 | Low | Tip-form HMAC key derived from the DB password | Fixed on `fix/review-low-findings-f6-f8`; harness check fails on `1fd63d6` and passes on the branch |
| F9 | Low | PHP verification scripts were Windows-only | Fixed (PR #78, merged `1fd63d6`) |

## HA-003-A-ARCH-R01 - current remediation (20 November 2026)

**Latest verified implementation: 3714b59d3a9e6af0074072789d57b5ffafb8be1c.** Fresh push44715760735 and PR44715769012 both passed105 disabled /238 enabled tests, recovery, browser/security and dependency checks. Authority-query p95 max7.1313ms <25ms; discovery budgets unchanged and met. Both34-entry original archives were downloaded/content-inspected; all21 PNGs match the visually reviewed reference. HANDOVER.md contains exact metrics, commands, hashes, expiry and retained failed attempts. Subsequent documentation-head CI/submission is identified in Issue#34/PR#32; independent G08/G10 confirmation, G11 owner acceptance and G12 merge are not self-approved. This supersedes progress snapshots below.


This section supersedes prior candidate-status statements below; historical evidence remains historical. Owner decisions D01-D08 and bounded G05-G09 authority are recorded in [Issue #34](https://github.com/Shiva721254/HappyAlmere/issues/34#issuecomment-7025018945). The owner-approved post-download evidence clarification and successful G05 preflight are recorded in [comment 7035023769](https://github.com/Shiva721254/HappyAlmere/issues/34#issuecomment-7035023769).

Branch `feature/ha-003-a`, draft PR #32; exact start `c5b61a362fd35522718401e558961e12d1b24bab`, accepted base `216df25c5656a979fcf67dfe3a16d07d7d66f154`. Exactly thirteen existing paths are authorized; no new tracked files, migrations, dependencies or workflow edits. No merge, public authentication, production data or next milestone. Claude independently reviews G10; G11 owner acceptance and G12 merge authority remain separate.

F01 (high runtime assurance gap), F02 (high independent cross-schema inventory gap) and F03 (high mutation-coverage gap) have implementation and test evidence ready for independent review; no confirmed exploit or breach is claimed. New bounded runtime, exhaustive independent reference, mutation cleanup and overhead checks passed both fresh runs; independent review remains outstanding. Highest prospective risks are retained authority after a mutation, altered accepted grants/migrations, and an invalid positive result; exact cleanup, protected blobs, positive controls and explicit mismatches address them. Artifact inspection is a bounded content check, not blanket certification. Synthetic local results do not close DEF-01-08, production key management, private authorization, recovery or capacity requirements.

R01 verification risk update: the a6df1ae PR run 44712698136 failed an unchanged discovery workload at p95 409.0267 ms against 250 ms; its push passed. Subsequent c41e82a push/PR both passed unchanged thresholds. Root cause remains unproven and the earlier failure is not erased; synthetic runner variability cannot be promoted into production capacity assurance. Test-evidence serialization is reduced in 3714b59 without reducing checks or samples; fresh verification passed in both3714b59 runs. Treat unexplained performance variability as medium priority for independent disposition; a repeated failure requiring discovery/runner changes needs a bounded scope amendment. Existing upload-artifact runtime/deprecation warnings are low-priority protected-workflow follow-up, not suppressed compiler failures. No new confirmed critical vulnerability has been established; F01-F03 retain high review priority until independently dispositioned.


Documentation date 19 November 2026. This is the canonical KNOWN_ISSUES register. [ARCH-04](https://github.com/Shiva721254/HappyAlmere/issues/21) resolved ten original and five residual technical findings within the accepted development scope; [owner decision](https://github.com/Shiva721254/HappyAlmere/issues/21#issuecomment-7021312167) accepted exact 6da4b25e7a291e08b8fb0feab1b75ff22e55d0e0 and eight future deferrals. Historical pending wording below is preserved, superseded only by these attributed scoped dispositions. No universal security certification or production readiness.

## Approved future obligations

The table retains original criteria, risk reason, responsible roles and gates from ARCH-04. **DEF-01–08 are now owner-approved deferrals** under comment 7021312167, not passed requirements, waivers, feature permission or legal exemptions. Role assignments require named accountable people before execution. Affected functionality remains unavailable until mandatory gates are met. Master AC10/13/17 remain partial for private/production scope; acceptance formalities were dispositioned separately.

| ID | Outstanding requirement / reason | Original linkage | Destination and responsible role | Future mandatory gate |
|---|---|---|---|---|
| DEF-01 | Private customer authorization absent by current scope | Master AC10; #4 AC12 | HA-003 #12, identity implementer/security reviewer | Account resource authorization tests before private accounts |
| DEF-02 | Private business authorization absent by scope | Master AC10; #4 AC12 | HA-004 #13, business implementer/security reviewer | Ownership/delegation/isolation before private business operations |
| DEF-03 | Live domain/trusted proxy/TLS not exercised by synthetic hosts | Master AC05/13 | HA-006 #16 / HA-009 #19, hosting/security owner | Actual approved domain/proxy/certificate verification before activation |
| DEF-04 | Production secret storage/rotation/key lifecycle absent | Master AC13 | HA-009/010 #19/#20, operations/security owner | Verified rotation/access/recovery/incident policies before production |
| DEF-05 | Production backup encryption and retention absent | Master AC17 | HA-009/010, DB/operations owner | Independent encrypted retained copies and restore proof before production |
| DEF-06 | Production measured RPO/RTO absent | Master AC17 | HA-009/010, DB/operations owner | Approved objectives and measured protected recovery exercise |
| DEF-07 | Concurrent/sustained capacity unknown; current sequential | Master AC11/16; #4 AC10 | HA-005 #15 / HA-009/010, performance/operations owner | Representative staging load/maintenance, approved thresholds |
| DEF-08 | Production infrastructure/security/operations outside synthetic scope | Master AC02/13/17/18 | HA-009/010, infrastructure/security owner | Independent operational readiness and specific release authorization |

## Governance reconciliation risks

Source Issue #23; severity is governance/integration classification, not a newly reproduced production vulnerability. All remain controlled risks pending independent verification; documentation alone does not resolve them.

| ID | Severity / impact | Responsible role | Required action and current evidence |
|---|---|---|---|
| GOV-R01-R01 | High: stale status overwrites acceptance | Codex / reviewer | Use #21 owner + #22 INT-G11; current indexes supersede historical snapshots |
| GOV-R01-R02 | High: decision provenance lost | Codex / reviewer | Preserve 871e7a3 and original reports/decisions; three-way comparison |
| GOV-R01-R03 | High: deferrals falsely marked passed | Owner / reviewer | Eight explicit mandatory gates above; private/production remains partial |
| GOV-R01-R04 | High: unauthorized feature execution | Owner / implementer | TASKS labels published designs only; no executable future assignment |
| GOV-R01-R05 | Critical: accepted migrations changed | Implementer / migration coordinator | All non-allowlisted blobs/modes equal; no DB access |
| GOV-R01-R06 | Critical: CI controls weakened | Implementer / reviewer | Workflow/tests/thresholds unchanged; on failure stop/report |
| GOV-R01-R07 | Critical: accidental main merge | Repository maintainer / owner | PR #3 stays draft; no merge authority; exact ref preservation |
| GOV-R01-R08 | Medium: duplicate canonical records | Documentation maintainer | Eleven responsibilities, reuse register, no KNOWN_ISSUES duplicate |
| GOV-R01-R09 | High: sensitive disclosure | Implementer / security reviewer | Scoped credential-pattern review, sanitized results only; no archives/credentials |
| GOV-R01-R10 | High: self-acceptance | ChatGPT / product owner | GOV-G07–10 and INT-G12 pending; submit and stop |
| GOV-TRC-001 | Provenance gap: ARCH-01 unavailable | Owner / reviewer | Retain reconstructed #4 attribution; recover authenticated reference if available, never invent |
| GOV-STATE-001 | Closed #5 mistaken for acceptance | Owner | Preserve closure history; new candidate has separate review/acceptance, no automatic issue action |
| GOV-PLAN-001 | Designs mistaken for approved critical path | Owner / architect | #11–20 published; HA-MASTER-EXEC-01 proposed, migration coordination unresolved |
| GOV-COORD-001 | Historical #9 overwrites later DB evidence | Codex / reviewer | Fresh branch from 719dbcc, five-path reconciliation; old PR preserved |
| GOV-VIS-001 | Administrative protection visibility limited | Owner / repository administrator | INT-G08 HTTP403 disposition retained; no claim full settings verified or permission to bypass |

[Acceptance](../../ACCEPTANCE.md) carries original criterion dispositions; [tasks](../../TASKS.md) assigns next actions. Existing SEC/PERF/UI/ARCH/GOV findings below remain historical with continuing applicable future obligations. Future new schemas, routines, privileges or PostgreSQL versions require new inventory; accepted zero-count exclusions are not permanent exemptions.

## Historical risk records — preserved verbatim below

## Current R02 verification and proposed risk disposition

Independent [ARCH-03 / Issue #14](https://github.com/Shiva721254/HappyAlmere/issues/14) identifies R-F01 through R-F04 as medium verification/evidence gaps and R-F05 as low documentation synchronization. No new critical/high defect was established. The [current implementation report](../reports/HA-002-implementation-report.md) maps each finding to tests and retains all original matrices. R-F01/R-F05 baseline missing evidence has been reconciled against actual same-head successful runs and the final Issue #10 handoff. R-F02/R-F03/R-F04 now have expanded verification candidates; independent closure remains pending.

Proposed future risk destinations, responsible roles, original criteria and required gates are explicit in that report. Master AC10 private authorization, AC13 production lifecycle and AC17 production recovery remain partial; master AC18 and original acceptance gates remain pending. Proposed HA-003/004/005/006/009/010 deferrals require owner disposition and are not waivers. No production readiness or new feature authorization. Earlier risk history below is preserved.

## Current HA-002-R01 review disposition

Independent HA-002-ARCH-02 findings F01-F10, their severity/classification and authority remain in [Issue #10](https://github.com/Shiva721254/HappyAlmere/issues/10). The [current implementation report](../reports/HA-002-implementation-report.md) maps every finding to correction and verification. These remediation candidates do not close risks by self-approval. Production encryption, secret rotation/storage/retention, operational RTO/RPO, capacity and infrastructure controls require explicit HA-009/010 disposition; private resource authorization remains HA-003/004. Existing risk entries below are preserved. No production readiness or compliance claim.

# HappyAlmere permanent security and engineering risk register

Last updated: 19 November 2026 (Europe/Amsterdam). Scope: V0.1, reviewed commit `7b6e082662fb5449cfae0a3586a91488db6ef880`, branch `fix/ha-001-r01`; remediation branch `fix/ha-001-r02`.

Authority: the owner's HA-001-R02 assignment and supplied **HA-001-ARCH-02 Independent Audit Findings Supplement**. SEC-F02?F06, PERF-F01?F02, UI-F01?F02, ARCH-F01 and GOV-F01 retain the supplied classifications, severity and deadlines. SEC-F01, QA-F01, QA-F02 and CODE-F01 were specified in the assignment without formal severity values; their provisional engineering priorities below are explicitly not attributed to the independent reviewer.

The owner now temporarily accepts documented residual risks for local synthetic-data development only under HA-001-CLOSE. V0.1's remote-CI condition is satisfied by run 44541406736 for the CI-corrected descendant a174aa7 (application/tests unchanged from cbe2def). Final foundation PR-head Ubuntu/Windows checks passed and PR #2 merged normally. This is not public deployment authorization or acceptance for production/customer data. Original per-finding R02 decisions below are historical; this limited owner decision supersedes their local acceptance-pending wording. Resolution milestones remain binding. Future requirements are not claims of currently exploitable defects or implemented capabilities. R02 stops before HA-002/HA-003. Responsible roles are assignments to roles, not claims that named people accepted them.

Source shorthand: `Web/`, `Application/`, `Infrastructure/` resolve under `HappyAlmere_V0.1_MVC/src/HappyCity.*`; `tests/` resolves under `HappyAlmere_V0.1_MVC/`. Other paths are repository-relative. R01 evidence is historical; fresh evidence and exact commands are in [the R02 report](../reports/HA-001-R02-independent-audit-remediation.md).

## SEC-F01 ? Development network isolation

- **Severity:** Not supplied by reviewer; Medium provisional engineering priority.
- **Classification:** Deployment-boundary verification requirement.
- **Current status:** Verified locally; independent closure pending.
- **Source evidence:** Web/Properties/launchSettings.json; .vscode/launch.json; scripts/verify-network.ps1; R02 network evidence.
- **Risk and scope:** Normal profiles must bind only to loopback. AllowedHosts and noindex cannot prevent network access. Command-line/environment overrides or forwarding could invalidate the local-only boundary.
- **Required resolution:** Keep normal launch URLs on localhost; verify actual process listeners and reject non-loopback interface connections. Do not publish, tunnel or forward the service.
- **Responsible milestone / deadline:** HA-001-R02; recheck before any deployment.
- **Verification requirements:** Inspect all owned listening sockets, test trusted HTTPS/HTTP redirect, and attempt connections to this machine through non-loopback interfaces. Record environment and limitations.
- **Responsible role:** Application engineer; security reviewer.
- **Risk acceptance decision:** Local synthetic use only; no public deployment approval.

## SEC-F02 ? Limited rate-limiting coverage

- **Severity:** Medium.
- **Classification:** Confirmed implementation limitation.
- **Current status:** Open; temporarily acceptable for a local synthetic-data prototype.
- **Source evidence:** Web/Program.cs; Web/Controllers/HomeController.cs; tests/HappyCity.FoundationTests/WebTests.cs; R01 reports and continuation ledger.
- **Risk and scope:** Only discovery has the 120/minute fixed-window search policy. Other routes/static assets are outside it. Process-local limits allow shared-IP interference, boundary bursts and distributed abuse.
- **Required resolution:** Design endpoint-sensitive layered limits, global resource/concurrency protection and trusted proxy handling. Evaluate distributed limiting for multiple instances and dedicated identity-operation limits. Preserve existing limiter in R02.
- **Responsible milestone / deadline:** Before public deployment.
- **Verification requirements:** Test sustained/concurrent/burst traffic, multiple clients, trusted proxies and fair legitimate access.
- **Responsible role:** Security architect; application/platform engineers.
- **Risk acceptance decision:** Reviewer describes temporary local synthetic acceptability only; no blanket owner risk acceptance.

## SEC-F03 ? Search data privacy and URL exposure

- **Severity:** Medium.
- **Classification:** Confirmed data-handling limitation with conditional privacy risk.
- **Current status:** Open.
- **Source evidence:** Web/Views/Home/Index.cshtml; Web/Views/Home/Privacy.cshtml; Web/Controllers/HomeController.cs; Web/appsettings.json.
- **Risk and scope:** GET q/category may enter URLs, browser history and infrastructure logs. No evidence of deliberate persisted customer search history. Warning and no-referrer reduce but do not eliminate accidental personal input.
- **Required resolution:** Define logging/retention, inspect actual hosting/proxy/telemetry, minimize or redact raw terms, review caching and provide protected sensitive enquiry flows. Ordinary nonsensitive search may retain GET. Preserve warnings in R02.
- **Responsible milestone / deadline:** Before public usage.
- **Verification requirements:** Trace synthetic identifiers through application/proxy logs, telemetry, analytics and storage; verify retention/redaction.
- **Responsible role:** Privacy owner; security/platform engineers.
- **Risk acceptance decision:** Pending; synthetic local input only.

## SEC-F04 ? Exception-handler interaction with future POST operations

- **Severity:** Medium.
- **Classification:** Potential future integration risk; not a reproduced V0.1 vulnerability.
- **Current status:** Deferred.
- **Source evidence:** Web/Program.cs; Web/Controllers/HomeController.cs; Web/Views/Home/Error.cshtml; tests/HappyCity.FoundationTests/WebTests.cs.
- **Risk and scope:** Exception re-execution can retain the original method. GET exception tests do not establish future POST routing/antiforgery behaviour or transactional rollback.
- **Required resolution:** Test valid/invalid POST exceptions, sanitized errors, no repeated side effects and rollback when data-changing features exist. Preserve antiforgery and current handler in R02.
- **Responsible milestone / deadline:** HA-003, before account-related POST release.
- **Verification requirements:** Authenticated/unauthenticated state-changing exception tests, including invalid tokens and transaction rollback.
- **Responsible role:** Identity/application engineer; security reviewer.
- **Risk acceptance decision:** Deferred requirement; no current exploit or acceptance inferred.

## SEC-F05 ? Secrets management and credential protection

- **Severity:** Medium.
- **Classification:** Future infrastructure security requirement.
- **Current status:** Deferred.
- **Source evidence:** .gitignore; AGENTS.md; SECURITY.md; Web/appsettings.json; R01 and R02 static scan evidence.
- **Risk and scope:** Ignore rules cannot prevent credentials in tracked C#/JSON/Markdown. Current V0.1 requires no database credentials; bounded scans are not proof of absence.
- **Required resolution:** Use protected development configuration/User Secrets and production secret storage; separate environments, least privilege, rotation/response, repeatable scans and sanitized templates. Permit a safe .env.example only if required. No real credentials or database work in R02.
- **Responsible milestone / deadline:** HA-002, before persistent database credentials.
- **Verification requirements:** Use synthetic credentials to test exclusion/scanner behaviour; review tracked source, templates, logs and reports for real secrets.
- **Responsible role:** Security/platform engineer; repository maintainer.
- **Risk acceptance decision:** Deferred; current credential protections retained, not a production secret-management implementation.

## SEC-F06 ? ASP.NET Core Data Protection key management

- **Severity:** Medium.
- **Classification:** Future identity and cryptographic infrastructure requirement.
- **Current status:** Deferred.
- **Source evidence:** Web/Program.cs; tests/HappyCity.FoundationTests/WebTests.cs; existing antiforgery results.
- **Risk and scope:** No persistent accounts or dedicated application key configuration exists. Framework-managed keys are not thereby proven insecure. Future restarts/multiple instances need deliberate key lifecycle and isolation.
- **Required resolution:** Define environment-specific storage, authorized identities, at-rest encryption evaluation, rotation/recovery and application isolation. Share keys only when needed; never commit them. No Identity/key infrastructure in R02.
- **Responsible milestone / deadline:** HA-003, before persistent authentication.
- **Verification requirements:** Verify tokens/authentication across controlled restarts, rotation and multiple instances when applicable.
- **Responsible role:** Identity/security architect; platform engineer.
- **Risk acceptance decision:** Deferred requirement; no finding of insecure current keys.

## QA-F01 ? Reproducible browser testing

- **Severity:** Not supplied by reviewer; Medium provisional engineering priority.
- **Classification:** Confirmed test reproducibility deficiency.
- **Current status:** Remediated locally; independent closure pending.
- **Source evidence:** scripts/verify-browser.cjs at reviewed commit; README.md; docs/DEVELOPMENT.md; package.json and package-lock.json in R02.
- **Risk and scope:** The submitted standard workflow depended on a machine-specific absolute Playwright installation path.
- **Required resolution:** Pin a development-only browser dependency and lockfile, document installation, retain responsive/security coverage and trusted TLS, audit dependencies.
- **Responsible milestone / deadline:** HA-001-R02.
- **Verification requirements:** Clean npm ci, pinned Chromium install, all 42 layouts and existing security/rate probes; direct/transitive npm audit.
- **Responsible role:** Test/application engineer.
- **Risk acceptance decision:** No residual risk acceptance implied; browser matrix limitations tracked in UI-F02.

## QA-F02 ? GitHub CI verification

- **Severity:** Not supplied by reviewer; Medium provisional engineering priority.
- **Classification:** Missing remote execution evidence and browser CI coverage.
- **Current status:** Submitted commit verified; revised browser workflow awaits authorized push/run.
- **Source evidence:** .github/workflows/build.yml; submitted run 44515481629; R02 report and submitted-ci.json.
- **Risk and scope:** Old reports did not establish remote CI. A locally passing revised workflow is not a GitHub result.
- **Required resolution:** Verify exact submitted SHA, preserve least permissions and immutable action pins, add reproducible trusted-HTTPS browser CI where practical and record actual new results after push authorization.
- **Responsible milestone / deadline:** HA-001-R02; revised remote run after authorized push.
- **Verification requirements:** Check workflow head SHA, jobs/steps/conclusions and browser artifacts. Never use old-run success as new-code proof.
- **Responsible role:** Repository maintainer; independent reviewer.
- **Risk acceptance decision:** Pending remote execution of R02; no push/merge authorization implied.

## PERF-F01 ? Representative database performance remains unverified

- **Severity:** Medium.
- **Classification:** Future performance verification requirement.
- **Current status:** Deferred.
- **Source evidence:** Infrastructure/DemoDiscoveryRepository.cs; Application/DiscoveryService.cs; Web/Controllers/HomeController.cs; docs/reports/evidence/HA-001-R01-refresh/README.md.
- **Risk and scope:** Six in-memory records and sequential localhost timing do not establish PostgreSQL scalability or latency. Async contracts/cancellation are foundations, not database implementation.
- **Required resolution:** Database-side filtering/sorting, bounded pagination, projections/no-tracking, cancellation, indexes, measured SQL and realistic synthetic datasets with latency monitoring. Do not implement PostgreSQL in R02.
- **Responsible milestone / deadline:** HA-002.
- **Verification requirements:** PostgreSQL integration/performance tests with documented datasets, infrastructure and workloads.
- **Responsible role:** Database/application engineer; architect.
- **Risk acceptance decision:** Deferred; no database benchmark or SLA claim.

## PERF-F02 ? Production concurrency and load capacity are unknown

- **Severity:** Medium.
- **Classification:** Missing performance verification evidence.
- **Current status:** Open.
- **Source evidence:** docs/reports/HA-001-R01-remediation-report.md; docs/reports/evidence/HA-001-R01-refresh/README.md; Infrastructure/DemoDiscoveryRepository.cs.
- **Risk and scope:** Existing warmed localhost sequential samples do not establish production throughput, concurrent users or resource limits.
- **Required resolution:** Define workloads/thresholds for sustained/spike/concurrent traffic, database contention, limiter behaviour, CPU/memory/pools, errors and recovery. No disruptive public testing in R02.
- **Responsible milestone / deadline:** Before public deployment.
- **Verification requirements:** Isolated production-like staging with synthetic data; record throughput, p50/p95/p99, resource use, failures and recovery.
- **Responsible role:** Performance/platform engineer; product owner for thresholds.
- **Risk acceptance decision:** Pending; no production capacity claim. Correct authoritative report path used; audit typo not propagated.

## UI-F01 ? Comprehensive accessibility verification outstanding

- **Severity:** Medium.
- **Classification:** Missing verification evidence.
- **Current status:** Open.
- **Source evidence:** Web/Views/Shared/_Layout.cshtml; Web/Views/Home/Index.cshtml; Web/wwwroot/css/site.css; scripts/verify-browser.cjs; R01 continuation ledger.
- **Risk and scope:** Semantic Dutch HTML, labels, visible focus and skip-link tests are positive but do not establish contrast, screen-reader, focus-order or magnification conformance.
- **Required resolution:** Proposed WCAG 2.2 AA engineering target subject to applicable requirements: contrast, keyboard, focus, announcements, names/descriptions, text resize/zoom/reflow, errors, target sizes and headings. Preserve existing controls in R02.
- **Responsible milestone / deadline:** Before public commercial release.
- **Verification requirements:** Automated checks plus manual keyboard/screen-reader testing; record actual violations and fixes. Automation alone cannot establish full conformance.
- **Responsible role:** Accessibility/UX specialist; frontend engineer.
- **Risk acceptance decision:** Pending; no WCAG certification claimed.

## UI-F02 ? Cross-browser and physical-device testing outstanding

- **Severity:** Medium.
- **Classification:** Missing compatibility verification evidence.
- **Current status:** Open.
- **Source evidence:** scripts/verify-browser.cjs; R01/R02 responsive evidence.
- **Risk and scope:** Chromium CSS viewport tests do not certify Firefox, WebKit/Safari, physical mobile keyboards, touch or device-specific accessibility.
- **Required resolution:** Define desktop Chromium, Firefox, Safari/WebKit, Android, iOS and tablet compatibility matrix with touch/keyboard interaction. R02 establishes reproducibility; broader device testing remains scheduled.
- **Responsible milestone / deadline:** Before public commercial release.
- **Verification requirements:** Run representative navigation/search/rendering/accessibility scenarios; record versions and distinguish emulation from physical devices.
- **Responsible role:** QA/UX engineer; product owner for supported matrix.
- **Risk acceptance decision:** Pending; seven Chromium widths are not physical-device acceptance.

## CODE-F01 ? Source maintainability

- **Severity:** Not supplied by reviewer; Low provisional engineering priority.
- **Classification:** Confirmed compressed source readability limitation.
- **Current status:** Remediated locally; independent closure pending.
- **Source evidence:** Web/Views/Home/*.cshtml; Web/Views/Shared/*.cshtml; Web/wwwroot/css/site.css at reviewed commit.
- **Risk and scope:** Compressed Razor/HTML/CSS makes review harder; no architectural rewrite is required.
- **Required resolution:** Format source while preserving content, selectors, variables, shared components, MVC boundaries and visual behaviour.
- **Responsible milestone / deadline:** HA-001-R02.
- **Verification requirements:** Whitespace-only source comparison, fresh builds/integration/browser tests and baseline screenshot comparison.
- **Responsible role:** Application/frontend engineer.
- **Risk acceptance decision:** No functional refactor or architecture change approved.

## ARCH-F01 ? Multi-city functionality is not yet implemented

- **Severity:** Planned architectural requirement; not a current security defect.
- **Classification:** Future functionality and architectural readiness.
- **Current status:** Deferred.
- **Source evidence:** Infrastructure/DemoDiscoveryRepository.cs; Web/Views/Home/Index.cshtml; Web/Views/Shared/_Layout.cshtml; Web/appsettings.json; AGENTS.md; proposed HA-002 architecture (not supplied or independently verified here).
- **Risk and scope:** Layered boundaries support extension, but Almere strings/demo data remain and no city resolver/table/relationships exist. Naming is not implemented isolation.
- **Required resolution:** Shared city entities, trusted domain-to-city resolution, city-aware catalog, invalid cross-city reference prevention and separate private authorization; reuse business rules. Preserve MVC; no early implementation.
- **Responsible milestone / deadline:** HA-002 for database/catalog foundations.
- **Verification requirements:** Add cities without duplicated architecture; test city queries/invalid references and unauthorized modifications when authorization exists.
- **Responsible role:** Architect; domain/database engineer.
- **Risk acceptance decision:** Architecture accepted in principle; future functionality remains unimplemented.

## GOV-F01 ? Existing V0.2 development sequencing exception

- **Severity:** Medium.
- **Classification:** Confirmed governance/integration concern reported by implementation audit.
- **Current status:** Open.
- **Source evidence:** R01 remediation and acceptance reports; audit supplement historical GitHub comparison; reported develop c2964ee.
- **Risk and scope:** Reported develop c2964ee predates formal V0.1 acceptance and has not been fully independently audited. Integrating without reconciliation may lose security/layout corrections or bypass gates. Historical comparison: reviewed branch three ahead/zero behind main; not a fresh comparison claim.
- **Required resolution:** Preserve history, obtain exact-version formal V0.1 approval, use authorized integration workflow, inspect V0.2 against HA-002, resolve conflicts, regress and document exception. No merge/reset/force-push/develop edits in R02.
- **Responsible milestone / deadline:** Before resuming HA-002.
- **Verification requirements:** Record authorized branch comparisons/SHAs, integration results, regression checks and deviations.
- **Responsible role:** Product owner; independent architect; repository maintainer.
- **Risk acceptance decision:** Open. Architecture/remediation direction approval is not final V0.1 approval or blanket residual-risk acceptance.

## HA-001-CLOSE acceptance boundary

The owner explicitly accepts the documented residual risks only during local synthetic-data development. Future controls remain unimplemented requirements with their original deadlines. Successful Ubuntu and Windows CI is recorded in the closure report; local-scope V0.1 acceptance is now recorded. GOV-F01 reconciliation is authorized on a dedicated branch; develop and its original PostgreSQL history must remain recoverable. Independent review of the HA-002 gap analysis precedes additional database features.

## Reconciliation disposition

GOV-F01 sequencing exception is documented: owner-authorized foundation merge through
PR #2 completed after checks; original develop c2964ee is preserved and integration
has its own branch. Integration/gap-analysis acceptance remains subject to independent
review, not automatic approval of existing V0.2 capabilities. ARCH-F01/PERF-F01/SEC-F05
master gaps remain tracked; no production or private-data authorization is inferred.

Integration local verification: 68 tests, 42 layouts, 190 security and five rate
assertions passed against PostgreSQL; loopback-only HTTP/HTTPS and database port
bindings were verified. The NUL-input compatibility regression is resolved by bounded
validation (HTTP 400), without relaxing TLS or other controls. Draft PR #3 and the
HA-002 gap analysis await independent review. This does not resolve deferred catalog,
secrets lifecycle, backup/restore or production-access requirements.


## HA-002-A recovery/design evidence

Local synthetic backup/restore is now demonstrated; [the implementation report](../reports/HA-002-implementation-report.md)
records scope, hashes, exact reconciliation, tests and open issue criteria. Archives and
generated credentials are protected/ignored, never uploaded. Host disk encryption,
production backup protection and separated backup/migration/owner roles are not claimed.
SEC-F05/ARCH-F01/PERF-F01 remain open for their residual requirements. A successful
baseline restore does not demonstrate UUID migration or recovery after its failure.


## HA-002-A forward implementation evidence update

Owner authorization: Issue #4 comment 7014717337; acceptance still pending.
SEC-F05: local role separation, protected ephemeral credentials, verified TLS and
restricted backup/restore now have execution evidence; rotation procedure documented.
Production secret lifecycle, host/backup encryption and retention remain unverified.
PERF-F01: 10,000 synthetic rows, bounded keyset traversal, plans and local timing are
now measured; no production capacity conclusion. PERF-F02 remains open.
ARCH-F01: shared catalog/city relationships now implemented/tested in isolation;
no live domain resolver or private cross-city authorization is claimed. GOV-F01:
histories remain preserved, governance PR #9 and primary PR #6 remain unmerged.
No future Identity/business/Data Protection requirement is marked implemented.
Docker address-pool exhaustion occurred during an extra rehearsal; task-private network
reuse resolves subnet consumption while preserving independent instances/volumes.
## HA-003-A candidate risk tracking

[Issue #26](https://github.com/Shiva721254/HappyAlmere/issues/26) supplies the following prospective risks; [#28](https://github.com/Shiva721254/HappyAlmere/issues/28) approves bounded controls, not production acceptance. All fifteen remain tracked through implementation verification and independent HA-003-A-ARCH-01. Owner is accountable; Codex implements/tests; ChatGPT reviews. Evidence: [Identity foundation](../database/identity-foundation.md), [acceptance](../../ACCEPTANCE.md). No risk is closed by source presence alone.

| ID | Risk | Severity | Control |
|---|---|---|---|
| IAM-R01 | Existing migration history overwritten | Critical | separate coordinated history |
| IAM-R02 | Credential data exposed to discovery | Critical | explicit grants/negative tests |
| IAM-R03 | Runtime migration authority | Critical | separate migration credentials |
| IAM-R04 | Duplicate accounts | High | physical uniqueness/concurrency |
| IAM-R05 | UUID namespace conflict | High | explicit UUIDv4 |
| IAM-R06 | Incompatible dependencies | High | exact version review/builds |
| IAM-R07 | Premature auth exposure | High | endpoint inventory/HTTP regression |
| IAM-R08 | Uncontrolled admin account | Critical | no privileged bootstrap A |
| IAM-R09 | Credential logs/artifacts | Critical | redacted synthetic evidence |
| IAM-R10 | Account concurrency errors | High | framework concurrency tests |
| IAM-R11 | Backup excludes identity | Critical | approved scope/actual restore |
| IAM-R12 | Global roles confused with scoped authority | High | explicit resource boundaries |
| IAM-R13 | Cross-context consistency failure | High | no speculative dependencies |
| IAM-R14 | Discovery regression | High | preserve accepted tests |
| IAM-R15 | Foundation mistaken for full authentication | High | explicit scope/release gates |
Proposed risks, not findings of existing vulnerabilities.

PRE-F01–08 compatibility controls: explicit context commands; scoped coordinated backups; runtime child environment allowlist; exact two Identity sequences; separate context/factory/history/snapshot; separate protected runtime config preserving debugger contract; explicit physical mapping; unchanged original recovery gate. Remaining package/CI/time-budget/startup/fixture-isolation risks require fresh execution. IAM-G05 package checks passed; production Data Protection, sessions, sensitive token protection, real accounts and all DEF-01–08 obligations remain deferred. Administrative visibility limitations and prior risk acceptance scopes below remain unchanged.
