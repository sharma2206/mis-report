# Dashboard authentication on port 7000

28 November 2026. HTTP cookie-session verification passed on the reported origin. **Browser Network verification: NOT VERIFIED.**

## Incident

On `http://127.0.0.1:7000`, the CSRF endpoint returned cookies with `Domain=mis-report.test`. That domain cannot be set by the IP host. The HTTP cookie jar discarded both cookies. Independently, the Sanctum stateful list included `127.0.0.1:8000` and the bare IP, but omitted `127.0.0.1:7000`. Sanctum matches the initiating page’s Referer or Origin including its port.

We reproduced a successful login response followed by a 401. The stateless login verified the credentials and returned the user, but issued no session cookie. React accepted that response and navigated to the dashboard. Both the identity endpoint and the KPI endpoint then failed at `auth:sanctum`, before the tenant or permission checks. The same application and account worked at `mis-report.test` before this change. No authenticated 403 was observed on the reported origin.

The current local database contained one tenant, one active user, 20 roles and 67 permissions. The earlier empty-database observation predates this run. PHPUnit previously forced `mis_reports`, the live local application database, and Laravel’s `RefreshDatabase` runs `migrate:fresh`. Prior test runs therefore targeted application tables. The pre-run contents of those tables and the extent of any historical data loss are unknown.

## Authentication flow

Laravel 12.74.0 uses Sanctum first-party SPA authentication backed by the Laravel `web` session guard. The React login form requests the CSRF cookie and calls the relative login URL. The login controller calls `Auth::attempt` and regenerates the session when available. Redux stores the user for display. Protected requests use the shared Axios client with credentials and XSRF support. Browser login issues no personal access token. Logout invalidates the session and regenerates the CSRF token.

`bootstrap/app.php` enables `statefulApi()` once. For matching frontend requests Sanctum applies cookie encryption, queued cookies, session startup, CSRF validation and session authentication. The CSRF initialization route uses the web middleware. The identity route is `GET /api/v1/auth/me`. The dashboard additionally requires the authenticated user’s tenant, an active account, a current password, and endpoint-specific scope. The KPI request below checks branch and department access and accepts `dashboard.view`, `financial.view` or `mis_report.view`. The administrator had `dashboard.view` and `branch.global_access`.

`HasRoles` reads active roles and unexpired assignments from the RBAC tables. It returns explicit permission slugs and caches them for 300 seconds per user and tenant. The backend does not derive these grants from the legacy role string. A cached grant can outlive assignment expiry until invalidation or cache expiry. This was not implicated in the reproduced 401. The API interceptor preserves login state on 403.

## HTTP request trace

All requests used `http://127.0.0.1:7000` with an initially empty, in-memory cookie jar per run. The client sent the matching Origin and dashboard Referer, JSON Accept and Content-Type, and X-Requested-With. Once the jar held an XSRF cookie, it also sent the decoded value in X-XSRF-TOKEN. No Authorization header was sent. The table describes response contents without disclosing identifiers or credentials.

| Request in order | Before | After | After-change response |
|---|---:|---:|---|
| GET /sanctum/csrf-cookie | 204 | 204 | Empty body, two cookies |
| POST /api/v1/auth/login | 200 | 200 | Success and user |
| GET /api/v1/auth/me | 401 | 200 | Success and user data |
| GET /api/v1/branches | 401 | 200 | Permitted branch data |
| GET /api/v1/analytics/kpi/chromepet/2026-11-28 | 401 | 200 | KPI data |
| GET /dashboard | 200 | 200 | Application HTML |
| GET /api/v1/auth/me and GET same KPI again | 401 each | 200 each | User and KPI data |
| POST /api/v1/auth/logout | 401 | 200 | Success and logout message |
| GET /api/v1/auth/me after logout | 401 | 401 | Unauthenticated JSON |

Before the change, only the CSRF and HTML responses set cookies, and the jar sent none. After the change every response set `XSRF-TOKEN` and `laravel-session`, and each subsequent request included both. The local settings use host-only cookies, path `/`, SameSite Lax and HTTP on loopback. The session cookie is HttpOnly. Sessions use MySQL with a 120-minute lifetime. The independent HTTP requests demonstrate server-side session retrieval. The feature test separately checks the rotated ID has an authenticated database row, sends the encrypted cookie to a fresh guard, ages the row to test expiry, and checks logout invalidation.

## Changes in this investigation

| File | Change |
|---|---|
| Local `.env` | Set APP_URL and FRONTEND_URL to `http://127.0.0.1:7000`, set SESSION_DOMAIN to `null` (host-only), and append `127.0.0.1:7000` to SANCTUM_STATEFUL_DOMAINS. Cleared the Laravel configuration cache. Credentialed CORS reads the exact configured frontend origin. |
| `.env.example` | Document the port-7000 origin, derive FRONTEND_URL from APP_URL and remove conflicting duplicate session settings. The production example retains secure cookies. |
| `phpunit.xml`, `tests/TestCase.php` | Route tests to the dedicated local MySQL schema `mis_reports_testing` and check the resolved database name before test migrations. Created that separate schema locally. |
| `tests/Feature/AuthTest.php` | Exercise port 7000 with actual issued cookies, a database session, fresh guards, expiry and logout. |
| `docs/dashboard-authorization-fix-report.md` | Replace the prior hostname assumption with this comparison. |

## Automated results

`php artisan test --compact` passed **109 tests with 360 assertions** against the dedicated MySQL test database. Coverage includes the CSRF and cookie-session lifecycle, anonymous access, permission denial, inactive and expired role assignments, department restrictions, branch authorization and tenant isolation. The live HTTP probe exercised CSRF enforcement outside Laravel's test environment.

## Browser acceptance

The browser access host was unavailable. The HTTP client fetched the page again and repeated its API calls. Browser execution of React, browser cookie acceptance and the affected user's DevTools responses still require verification.

1. Open a fresh private window at **http://127.0.0.1:7000/login**. In DevTools Network enable **Preserve log**, then sign in.
2. Inspect the CSRF request for 204. In Application → Cookies verify both cookie names appear under the IP host. Login should return 200 with the XSRF header present. Inspect cookie names and attributes only.
3. Refresh the dashboard. In Network select the page-initiated Fetch/XHR requests to `/api/v1/auth/me` and the KPI URL. Both should return 200. Opening the identity URL directly in the address bar can omit the Origin and Referer that Sanctum uses to classify SPA requests.
4. Log out, then reload. The next protected identity request should return 401. If an authenticated dashboard request instead returns 403, record the endpoint, selected branch and response code such as `BRANCH_DENIED` or `PERMISSION_DENIED`. That requires a separate account-specific diagnosis.

