# HIMS Production Readiness Remediation Report

**Assessment date:** 2026-11-27  
**Decision:** **NO-GO**

## Executive summary

The repository received a focused production-hardening pass covering SQL binding, tenant/branch/department authorization, password recovery and expiry, request correlation, authentication bootstrap, import limits, dependency vulnerabilities, and container topology. All tests executable in the supplied workstation pass. Production release is still prohibited because legacy wildcard authorization remains enabled, the MySQL-only suite was not run, and the supplied environment has no Docker, HIMS credentials/grants, production TLS endpoint, backup infrastructure, representative load data, approved retention policy, or approved HIMS reconciliation totals.

## Baseline and verification

- Runtime: PHP 8.3.30, Laravel 12; React/Vite frontend.
- Local database test driver: SQLite. MySQL-specific cases explicitly skip rather than falsely emulate MySQL functions.
- `php artisan test`: **84 passed, 11 skipped, 0 failed, 182 assertions** (5.41s). All 11 skips state that MySQL is required.
- `npm.cmd test -- --run`: **2 files, 5 tests passed, 0 failed**.
- `npm.cmd run build`: **PASS**, 2,855 modules transformed. The ECharts vendor chunk is 1,145.91 kB and remains a performance warning.
- `composer audit --locked`: **No security vulnerability advisories found**.
- `npm.cmd audit --omit=dev`: **0 production vulnerabilities**.
- `vendor\\bin\\pint --test`: **FAIL** because the pre-existing codebase has broad formatting debt. No auto-format was applied because it would rewrite many unrelated/user-owned files.
- Docker and MySQL CLIs/daemons are unavailable on this workstation.

## Production readiness dashboard

| ID | Requirement | Status | Evidence / remaining gate |
|---|---|---|---|
| SEC-001 | Raw SQL interpolation removed | PASS | Operational date inputs are validated and raw aggregate values use bindings. Injection payload test passes in `BranchAuthTest` (422 before query execution). |
| SEC-002 | Department and role-branch isolation tested | BLOCKED | User/role branch intersection, department middleware, tenant filtering, no-assignment denial and global permission behavior are implemented; SQLite tests pass. Acceptance explicitly requires the complete matrix on MySQL, which is unavailable. |
| SEC-003 | Legacy wildcard roles migrated and disabled | FAIL | `HasRoles` still permits legacy fallback for users without an RBAC assignment; regression tests confirm this behavior. Production user mapping and approval evidence are unavailable, so disabling it would risk lockout. |
| DB-001 | MySQL suite passes without skips | BLOCKED | Local suite: 84 pass / 11 MySQL-only skips. No MySQL server/client or Docker is installed. |
| DB-002 | HIMS credentials demonstrably read-only | BLOCKED | Configuration separates the HIMS connection, but no database credentials or `SHOW GRANTS` evidence were supplied. No destructive probe was attempted. |
| SEC-004 | Import/hostile-file protections verified | FAIL | CSV size, MIME/extension, row limits, randomized storage, non-public storage, cleanup, and explicit tenant context are implemented. Required XLSX/ZIP-bomb, formula-injection, throttling, duplicate execution, and full hostile-fixture matrix are not complete. |
| SEC-005 | Password expiry/recovery implemented | PASS | Configurable expiry, strong single-use expiring reset token, neutral recovery response, history rejection, session/token revocation, and tests for expiry/token reuse pass. |
| SEC-006 | Internal exceptions hidden | FAIL | Request IDs and a production generic exception renderer are implemented. Some controllers still catch exceptions and return exception messages directly, so the global renderer cannot guarantee complete coverage. |
| SEC-007 | React auth bootstraps from `/auth/me` | PASS | Singleton bootstrap initializes loading state, hydrates the store, and gates protected routes. Bootstrap/protected-route tests pass; 403 does not clear auth. |
| QA-001 | Frontend automated tests | FAIL | Vitest/jsdom infrastructure runs in CI-compatible command and 5 auth/protected-route tests pass. The required login, logout, navigation, import, dashboard, branch/department and error-flow matrix is incomplete. |
| DEVOPS-001 | Clean-checkout Compose deployment | BLOCKED | Multi-stage PHP/Node image, Nginx target/config and Compose topology were implemented. Docker is unavailable, so clean-checkout build, health, migration, and connectivity evidence cannot be produced. |
| DEVOPS-002 | Queue/scheduler supervision | BLOCKED | Compose defines restartable queue and `schedule:work` services with graceful stop windows. Runtime restart, durability and scheduled-execution tests require Docker/queue infrastructure. |
| SEC-008 | Non-root DB credentials/managed secrets | BLOCKED | Compose uses a dedicated application DB user and a distinct required root password; `.env.example` documents secure injection. Production grants, secret manager and rotation evidence require deployment access. |
| SEC-009 | SSL/CSP/cookies/CORS/Sanctum | BLOCKED | Production CSP removes unsafe script directives; secure/HttpOnly/SameSite settings are documented. Real certificate, HSTS/proxy, origin/CORS and Sanctum-over-HTTPS verification require the production endpoint. |
| SEC-010 | Audit retention/access approved | PENDING APPROVAL | Audit API is permission/branch scoped. The hospital must approve legal retention, archival, export and sensitive-field rules before cleanup automation is safe. |
| OPS-001 | Backup restoration rehearsed | BLOCKED | No backup destination, encryption keys, isolated restore environment, RPO/RTO or database access was provided. |
| PERF-001 | Representative performance testing | BLOCKED | Production-like anonymized volume, concurrency environment and MySQL telemetry are unavailable. The production build additionally reports a 1.146 MB ECharts chunk to optimize. |
| DATA-001 | KPI reconciliation approved | PENDING APPROVAL | No approved HIMS source totals, calculation sign-off, tolerance, time-boundary policy or stakeholder approval was supplied. |

## Implemented remediation

- Bound user-controlled dates in operational aggregates and rejected malformed/injection date filters.
- Intersected direct user branch assignments with active, non-expired role branch restrictions; fixed tenant-aware permission-cache invalidation.
- Enforced department middleware on analytics/operational routes and propagated authorized departments into analytics filters.
- Added configurable CSV upload/row limits, basename handling, non-public storage and guaranteed temporary-file cleanup.
- Added password expiry middleware and secure forgot/reset flows with history and session/token revocation.
- Added request-ID middleware and generic production exception rendering.
- Added a single `/auth/me` frontend bootstrap and protected-route initialization gate.
- Tightened production CSP and documented secure session settings.
- Added frontend test infrastructure and upgraded vulnerable Composer/npm production dependencies.
- Added multi-stage runtime images, Nginx front controller, non-root PHP-FPM runtime, dedicated app database credentials, queue worker and scheduler services.

## Principal changed files

- Security/auth: `bootstrap/app.php`, `routes/api.php`, `app/Http/Controllers/Api/AuthController.php`, `app/Http/Middleware/AssignRequestId.php`, `app/Http/Middleware/EnsurePasswordIsCurrent.php`, `app/Http/Middleware/EnsureDepartmentAccess.php`, `app/Http/Middleware/SecurityHeaders.php`.
- Authorization/query safety: `app/Models/User.php`, `app/Services/AuthorizationService.php`, `app/Services/RoleService.php`, `app/Repositories/OperationalRepository.php`, `app/Http/Controllers/Api/OperationalController.php`, `app/Http/Requests/AnalyticsRequest.php`.
- Imports: `config/imports.php`, `app/Http/Requests/MISUploadRequest.php`, `app/Http/Requests/MISUploadSingleRequest.php`, `app/Services/CsvProcessingService.php`, `app/Jobs/ProcessCsvImportJob.php`.
- Frontend: `resources/js/components/auth/AuthBootstrap.jsx`, `resources/js/store/authSlice.js`, `resources/js/main.jsx`, `resources/js/routes/index.jsx`, `resources/js/test/*`, `vite.config.js`.
- Deployment/dependencies: `Dockerfile`, `compose.yaml`, `docker/nginx/default.conf`, `.env.example`, `composer.lock`, `package.json`, `package-lock.json`.
- Tests: `tests/Feature/AuthTest.php`, `tests/Feature/BranchAuthTest.php`, frontend tests under `resources/js/test`.

## Required release-gate actions

1. Map every legacy-role user to approved explicit RBAC assignments, produce a before/after audit, then remove the fallback and rerun authorization tests.
2. Run the entire suite against the target MySQL version with zero unexplained skips; validate migrations, rollback, indexes, JSON, foreign keys and transactions.
3. Obtain HIMS `SHOW GRANTS` (or equivalent) proving SELECT-only access with a dedicated reporting account.
4. Complete hostile import/export coverage, eliminate direct exception-message responses, and complete the required frontend test matrix.
5. Build and exercise Compose from a clean checkout, including Nginx/PHP-FPM, migrations, health checks, worker restart and scheduler execution.
6. Verify production TLS, HSTS, trusted proxies, CORS, cookies and Sanctum using the real origins and managed secrets.
7. Approve retention/RPO/RTO policies, perform and time an encrypted isolated restore, execute representative load tests, and obtain signed KPI reconciliation.

## Final decision

**NO-GO.** Fifteen of the eighteen requirements are currently FAIL, BLOCKED, or PENDING APPROVAL in ways that directly prevent a production-readiness declaration. Passing local regression/build and dependency audits are necessary evidence, but do not substitute for MySQL, infrastructure, operational recovery, security-policy, and business-data verification.
