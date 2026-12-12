# Hospital MIS application audit

Reviewed on 12 December 2026. The review covered authentication and access, branch and department isolation, administration, HIMS CSV imports, reporting and analytics, exports, notifications, queue and scheduler configuration, the web application shell, and container build configuration.

## Changes implemented

| Area | Finding and fix |
| --- | --- |
| Access and privacy | Scoped the MIS dashboard summary and import history to authorized branches. Operations Center applies department assignments at query time and shows branch-wide bed percentages only for branch-wide views. Print preview shares the MIS export permission and account checks. Notification responses return activity metadata with branch scoping. Report responses and sensitive API responses instruct HTTP caches to avoid storage. |
| Import integrity | The current successful batch can be rolled back. Older or failed batches cannot remove current data. Single-file imports record the success log in the same transaction as replacement. Rollback uses the same source lock and records deletion and audit history in one transaction. Recovering a removed batch requires reimporting the approved CSV. |
| Controller and UI structure | Split MIS import operations from report delivery, moved rollback to a service, and moved Operations date and scope handling into a form request. The frontend uses one page and permission catalog for route guards, navigation, and default landing pages. |
| User experience | Mobile navigation starts closed and supports Escape, focus restoration, and skipping to page content. Session verification failures offer a retry before opening protected pages. Import history filters the server results before pagination and shows errors distinctly from empty results. |
| Performance | Registered only the ECharts modules used by the application. The production chart chunk fell from about 1,146 kB to 656 kB minified, about 43%. The MIS dashboard summary loads authorized branches in one report query. Nginx configuration enables caching and compression for versioned static assets. |
| Runtime and dependencies | Readiness returns HTTP 503 when MySQL is unavailable. The database queue reservation exceeds the worker timeout. Docker builds exclude local environment files, database copies, and storage. Composer validates its dependencies in a build stage with the production PHP extensions. Updated Pint and the npm development dependencies flagged by registry advisories. |

## Verification results

- The isolated MySQL suite passed 134 tests with 652 assertions. Tests cover department-scoped occupancy, rollback eligibility, print access, notification privacy, and readiness failure handling.
- The frontend suite passed 36 tests. A production build passed, and headless Chrome verified the permission-based landing page, mobile menu focus and Escape behavior, Surgery trend, and OT heatmap with fixture data.
- Live Composer and npm audits reported zero advisories after the updates. CI now checks npm development dependencies alongside production dependencies.

## Remaining gaps and verification

| Priority | Area | What remains |
| --- | --- | --- |
| High | Deployment and recovery | Verify a clean Compose build, Nginx and PHP-FPM routing, HTTPS, cookies, CSP, queue restart, and scheduled delivery in the target environment. Rehearse an isolated backup restore and verify production database grants. Docker was unavailable on the review workstation. |
| High | Data and report definitions | Verify read-only HIMS access or approved extracts. Complete source coverage for billing, IP/ER, surgery, bedside census, appointments, and referral linkage where the daily workbook needs them. Finance and Operations need to reconcile source totals and definitions before using the workbook as an acceptance baseline. |
| High | Access rollout | Review effective branch and department assignments in the deployment so staff see their intended scope. Migrate legacy accounts to approved explicit roles and verify access before retiring legacy permissions. Confirm audit retention and access rules with the system owner. |
| Medium | Import operations | Expand CSV fixtures for duplicate, malformed, and interrupted uploads. Document retention and approved recovery procedures for replaced source files. Establish representative upload and export sizes before moving additional large workflows to the queue. |
| Medium | Structure and performance | Continue extracting authentication and user administration workflows as they change. Profile Operations and Business Review query plans, memory, and throughput against representative data. The chart bundle still exceeds the current 600 kB build threshold. |
| Medium | Product and accessibility | Expand end-to-end browser coverage for real sign-in, authorized navigation, import and export, and scheduler visibility. Verify keyboard and screen-reader behavior across all pages. Agree the scope for monthly-only output, new report exports, and run history before implementing them. |

## References

- [OWASP HTTP security response headers](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html)
- [Apache ECharts selective imports](https://echarts.apache.org/handbook/en/basics/import/)
- [Laravel queue expiration and timeouts](https://laravel.com/docs/12.x/queues#job-expirations-and-timeouts)
- [Laravel Pint advisory](https://github.com/laravel/pint/security/advisories/GHSA-x3fj-vxgr-g763)
- [HIMS and Business Review approvals](brm-closure/approval-requests.md) · [Deployment runbook](business-review-deployment.md) · [CI workflow](../.github/workflows/misreport.yml)
