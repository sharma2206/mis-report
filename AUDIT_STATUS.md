# Executive HIMS audit | 18 December 2026

**Release decision - HOLD.** Local engineering review only. No deployment, production migration, patient export or external email. No approval of clinical, finance or legal accuracy is implied.

## Findings register

Counts cover specific engineering findings in this pass. Unverified controls below are separate release gates.

| ID | Impact | Before | Change and status |
|---|---|---|---|
| C1 | Critical | Scheduled work could run without an active tenant | Commands fail closed. Jobs require active tenant. Fixed locally, test with queues faked |
| H1 | High | Individual KPIs bypassed department scope | Enforce authorization and propagate assigned filters. Fixed locally |
| H2 | High | Whole-branch scheduled delivery could reach restricted recipients | Limit to active unlocked admin/manager users with report and global access. CLI email only narrows recipients. Fixed locally, confirm recipient roster before enabling |
| H3 | High | Queued report payload exposed to queue readers | Encrypt newly dispatched jobs. Fixed for new payloads. Secure existing backlog separately |
| H4 | High | Source catalog could reveal other branches and adapter metadata | Scope detection and successful import times, suppress arbitrary metadata. Fixed locally |
| H5 | High | Invalid occupancy denominator produced a numeric result | Return null for absent or zero capacity and department-scoped individual KPI. Fixed in KPI service |
| M1 | Medium | Reversed KPI intervals accepted | Ordered ISO date validation. Fixed |
| M2 | Medium | SPA fallback could mask invalid API routes | Exclude API paths. Fixed |
| M3 | Medium | Date functions could prevent index range scans | Direct date comparisons. Fixed query shape, speed unmeasured |
| M4 | Medium | KPI methodology absent in API | Added formula, numerator, denominator, filters, exclusions, period and definition time for ten seeded metrics |
| M5 | Medium | Chart chunk exceeds build warning threshold | Open. 655.96 kB minified, 222.59 kB gzip. Profile chart loading before changing bundling |
| L1 | Low | jsdom scrollTo warning | Open. Verify scrolling in real browsers |

Thirteen tracked including M6 below. Eleven addressed locally. Two remain open.

## Module status and use

- Executive dashboard and filters - select branch and period. Source Health now shows latest successful non-rolled-back import across selected branches. This timestamp does not prove complete coverage. PageDateBar adds fullscreen where supported. Confirm keyboard, mobile and browser behavior in staging.
- Registration, lab and radiology - existing import and analytics modules, synthetic latest-version and isolation coverage. Original CSV row anomalies and end-to-end counts remain unverified against the supplied files.
- OPD - Eloquent union counts distinct visit IDs with UHID fallback. Null UHID excluded even when visit ID exists. Reconcile multiple same-day visits and fallback collisions with registration owners.
- IPD and emergency - admissions and discharges use their respective event dates. Census excludes same-day discharges. Verify branch bed history and transfer rules.
- Finance, pharmacy and packages - signed sale, active and refund amounts, pharmacy subset, paid collections and consumption remain separate. Check signed totals and reversals against ledger before publishing.
- OT, procedures, insurance/TPA, quality and operations - partial. Surgery and payer data do not establish claim settlement, clinical outcomes or bed movement. Inventory, claims and bed movement need approved feeds. No invented values.
- Advanced analytics - historical comparisons, drill-downs, fiscal targets, peak-hour coverage, anomaly thresholds and forecasting have not been certified across modules. Require approved definitions, sufficient history and held-out validation before publishing projections.
- Administration, reports and exports - existing access and export suites run locally. Scheduled delivery changed. Review explicit manual email permissions, revocation after enqueue, audit retention and attachment handling before enabling outbound mail.
## Import triage and reconciliation

Additional medium issue M6 addressed after the first pass. Repetitive column errors now produce a count and five record numbers with actual widths. Final total 13 findings, 11 addressed (1 critical, 5 high, 5 medium), 2 open (1 medium, 1 low). The three Downloads paths were unavailable. This change improves diagnosis only. Blank records and surplus empty columns are tolerated. Short rows or extra populated fields still fail the preview. Check quoting and embedded newlines in a de-identified export before retrying.

For each source, use a synthetic staging preview, compare per-day and branch counts, confirm the approved import, then re-preview to check duplicates. Reconcile signed amounts, distinct encounters and event dates to a hospital-approved control report. Record the source version and variance. Test rollback in isolation. Do not infer missing data from a zero.

## Engineering evidence

Baseline 145 Laravel tests (851 assertions), 40 frontend tests, successful production build. Final Laravel run passed 149 tests with 864 assertions in 60.39 seconds, including OP, methodology and malformed CSV coverage. Frontend 40/40 across 16 suites, Vite build 25.03 s. Composer production platform check passed locally on PHP 8.3.30. git diff --check clean. Test times are not request latency benchmarks.

No schema changes. Eloquent scopes and bound query builder values used for the changed analytics. The OP union replaces a raw aggregate. Check both union arms with EXPLAIN on staging, including temporary-table use. Source timestamps use up to nine separate MAX queries instead of streaming import history. Measure query count, p95 and memory with representative tenant volumes. Audit remaining legacy raw expressions separately. Verify foreign keys, orphan counts, duplicate natural keys, collation and date boundaries on an anonymized database copy before any index migration.

## Privacy, AWS and deployment gates

- Review DPDP applicability and phased commencement with privacy counsel using the [official notification](https://www.meity.gov.in/static/uploads/2025/11/c56ceae6c383460ca69577428d36828b.pdf). Document purposes, access reviews, retention and erasure, processor contracts, breach response and patient rights workflows. No compliance certification. Check logs, audit addresses, failed queues and exports for identifiers. Test revoked access and cross-tenant downloads.
- Proposed staging architecture uses HTTPS at an ALB, private app and worker tasks, private encrypted RDS with point-in-time recovery, protected Redis and private encrypted export storage. Keep secrets in Secrets Manager with least-privilege roles. Verify production debug off, allowed origins, secure cookies, shared APP_KEY and session configuration. No AWS environment was inspected.
- Build immutable artifacts from lockfiles. Run dependency advisory scans, migrations review, isolated restore rehearsal, load tests, authenticated browser journeys and CSV/PDF/Excel checks. Record recovery objectives and restore timings. Verify alarms for health endpoints, error rates, latency, queue age, failed jobs and missed imports. Avoid patient identifiers in monitoring.
- Before approved release, snapshot data, verify /up and API health, run one scheduler, restart workers with matching keys, verify all six scheduled entries and test with a mail sink. Check authorized recipient lists before enabling deliveries. On failure pause scheduling and workers, revert to previous image and config, quarantine incompatible encrypted jobs and repeat smoke tests. Restore only after incident review and approval.

## File inventory

Created AUDIT_STATUS.md. Modified files for this pass follow. Existing edits in DiagnosticAnalyticsService.php and PatientRegistrationAnalyticsService.php were retained separately.
- app/Console/Commands/SendBrmReport.php
- app/Console/Commands/SendMisReport.php
- app/Http/Controllers/Api/IntelligenceFoundationController.php
- app/Http/Controllers/Api/KpiController.php
- app/Jobs/EmailBrmReportJob.php
- app/Jobs/EmailReportJob.php
- app/Services/DashboardKpiService.php
- app/Services/KpiEngine.php
- app/Services/ReportRangeImport.php
- app/Services/SourceCapabilityService.php
- resources/css/app.css
- resources/js/components/dashboard/SourceHealth.jsx
- resources/js/components/ui/PageDateBar.jsx
- resources/js/services/api.js
- routes/api.php
- routes/web.php
- tests/Feature/AdmissionRangeImportTest.php
- tests/Feature/KpiEngineTest.php

## Follow-up audit | 24 December 2026

The local review covered the dashboard, monthly analytics, import and rollback refresh, queued reports, Business Review exports, and dependency advisories. The release hold and staging checks from 18 December still apply.

| Finding | Local correction |
|---|---|
| OP visits could be counted repeatedly across billing days | The dashboard and monthly comparison share the same distinct visit key per branch and period. Missing visit IDs use UHID. Rows with null UHID are excluded. Daily encounter reports retain their day-based counts. |
| Occupancy used unfiltered admissions and could display a misleading percentage | The dashboard applies admission filters, returns unavailable counts for missing admission sources, and suppresses percentages for department scopes and incomplete capacity. |
| Imports and rollbacks left reports stale in the browser | Both actions invalidate cached queries, including multi-branch and year-over-year reports. |
| Queued reports could be delivered after access was revoked | Delivery checks the active branch and current permissions. Manual MIS jobs check the requesting account. Scheduled MIS and BRM jobs recheck recipient eligibility. |
| Business Review exports were readable in the cache | New jobs and export files use encryption. Downloads use private, no-store headers. Prior tickets retain their original 15-minute expiry and format. |
| Registry advisories affected two dependencies | Updated Axios to 1.23.0 and League CommonMark to 2.11.2. Full npm and Composer scans returned zero known advisories. |
| Session cleanup could make the logout test fail intermittently | The test restores the authenticated session snapshot even when the expired database row was removed. |

The OP query now uses a distinct subquery in place of the earlier union. Check its execution plan and memory use with representative data. The frontend suite passed with three workers after timeouts during a concurrent build. The local Node 25 runtime is outside Vitest's declared range. CI uses Node 22. The chart bundle warning remains open.

Final local verification passed 157 Laravel tests with 1,003 assertions, 47 frontend tests, the Vite production build, Composer platform requirements and git diff --check.

