# Phase 2 – Executive Dashboard and BRM Audit

**Audit date:** 2026-12-01

## Dashboard inventory

| Route                | Page                | Existing data sources                                                                                                                 | Filters                                                                                                                                              | Notes                                                                                                       |
| -------------------- | ------------------- | ------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `/dashboard`         | Executive Dashboard | MIS dashboard, KPI, daily trend, payer mix, patient mix, service revenue, admissions, IP, surgery, OP, collection, doctor performance | Branch, date range, department, doctor, patient type, gender, age, payment, specialty, ward, corporate, insurance, payer, service category, referral | Tabbed overview, revenue, volume, analytics, IP, surgery, OP, collection, service, doctors; real API-backed |
| `/branch-comparison` | Branch Comparison   | Branch comparison analytics                                                                                                           | Branches, date range                                                                                                                                 | Real branch metrics and charts                                                                              |
| `/patient-analytics` | Patient Analytics   | Patient analytics API                                                                                                                 | Existing branch/date scope                                                                                                                           | Dedicated patient analysis route                                                                            |
| `/payment-analytics` | Payment Analytics   | Collection/payment analytics                                                                                                          | Existing branch/date scope                                                                                                                           | Dedicated payment analysis route                                                                            |

## BRM inventory

| Route/section                       | Existing module             | Backend section                            | Existing capabilities                                                                              |
| ----------------------------------- | --------------------------- | ------------------------------------------ | -------------------------------------------------------------------------------------------------- |
| `/brm`                              | Legacy BRM report           | MIS export and doctor/department analytics | Doctor and department revenue, export, date range, branch                                          |
| `/business-review/overview`         | Executive overview          | `overview`                                 | Gross/net revenue, target, growth, IP/OP/ER, volume, collections, outstanding                      |
| `/business-review/revenue`          | Revenue                     | `revenue`                                  | Gross/net, OP/IP/ER, pharmacy, growth, target, achievement, variance                               |
| `/business-review/targets`          | Target achievement          | `targets`                                  | Actual, target, prorata target, achievement, variance                                              |
| `/business-review/branches`         | Branch performance          | `branches`                                 | Net revenue, growth, contribution, OP/IP/ER, achievement                                           |
| `/business-review/specialities`     | Specialty performance       | `specialities`                             | Net revenue, volumes, growth, contribution                                                         |
| `/business-review/ip`               | IP                          | `ip`                                       | IP volume, discharges, elective/emergency, revenue                                                 |
| `/business-review/op`               | OP                          | `op`                                       | OP volume and revenue                                                                              |
| `/business-review/er`               | ER                          | `er`                                       | ER volume and revenue                                                                              |
| `/business-review/operational-kpis` | Operations                  | `operational-kpis`                         | ALOS, census, occupancy, ARPOB, surgeries                                                          |
| `/business-review/mri`              | MRI                         | `mri`                                      | OP/IP MRI units, revenue, daily average, ARPP, billed units                                        |
| `/business-review/collections`      | Collections and outstanding | `collections`                              | Opening/closing AR, sales, collections, TDS, credit notes, write-offs, adjustments, reconciliation |
| `/business-review/brm-actions`      | Minutes/actions workflow    | Workflow API                               | Meetings, actions, history, permissions                                                            |
| `/business-review/reconciliation`   | Data reconciliation         | Workflow/API                               | Source evidence and reconciliation review                                                          |

## Existing KPI and calculation sources

- Dashboard KPI totals are calculated in `AnalyticsController::kpi` and the existing KPI service/`KpiData` DTO.
- Dashboard revenue, collections, visits, admissions, discharges, ER, occupancy, surgeries and patient totals remain backend-derived.
- BRM metrics are declared centrally in `app/Services/BusinessReview/ReviewMetrics.php`.
- BRM derived calculations include operational ALOS/census/occupancy/ARPOB, MRI metrics, revenue growth/target/achievement and collection/AR reconciliation.
- The frontend must preserve these definitions and must not duplicate or change them.

## Existing APIs

- `/api/v1/analytics/kpi/{branch}/{date}`
- `/api/v1/analytics/charts/daily-trend`
- `/api/v1/analytics/charts/payer-mix`
- `/api/v1/analytics/charts/patient-mix`
- `/api/v1/analytics/charts/dept-revenue`
- `/api/v1/analytics/admissions`
- `/api/v1/analytics/ip-demographics`
- `/api/v1/analytics/surgery-detail`
- `/api/v1/analytics/op-metrics`
- `/api/v1/analytics/collection`
- `/api/v1/analytics/service-revenue`
- `/api/v1/analytics/doctor-performance`
- `/api/v1/business-review/{section}`
- `/api/v1/business-review/exports/{section}`
- `/api/v1/business-review/evidence`
- `/api/v1/mis/{branch}/export-brm`

## Accuracy constraints observed

- Unique patients are distinct UHIDs; OP/IP/ER and billed-unit measures must not be conflated.
- MRI billed units and completed/operating MRI denominators remain distinct source concepts.
- Occupancy uses backend bed/bed-day logic and must not infer historical capacity from current bed_count.
- BRM refund/sign conventions and AR bridge reconciliation remain backend-owned.
- Specialty amounts with unmapped specialty names must be retained by backend result shapes; frontend must not silently discard them.

## UI components requiring redesign

- Dashboard PageHeader and tab shell.
- CommandCenter KPI and chart containers.
- GlobalFilterBar visual standardization.
- BRM legacy summary cards and topbar.
- Business Review outer shell and section navigation.
- ReviewFilters, ReviewReports, metric cards, trend cards and source-entry tables.
- ReviewWorkflows and reconciliation screens.

## Missing or ambiguous functionality

- A formal dashboard compare-period selector exists only where Redux/API parameters support it; no frontend value should calculate its own growth if backend data does not provide it.
- BRM yearly/monthly navigation is supported through filters and backend reporting periods, but visual navigation was inconsistent.
- Some revenue, target and opening/closing AR values can be source-verification pending and are intentionally displayed as pending.
- No separate static KPI definitions will be invented in React.
