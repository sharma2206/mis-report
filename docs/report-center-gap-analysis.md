# Report Center gap analysis

Audit and implementation date: 5 December 2026. Scope covers the Report Center catalog, the reports it opens, and the existing download, email and scheduler interfaces.

| Phase | Finding | Status |
| --- | --- | --- |
| 1. Catalog and access | Report cards appeared regardless of destination permissions, and hard-coded timestamps looked like actual runs. | Complete. The catalog checks route permissions, counts accessible reports, supports search and category filtering, and identifies configured schedules. The scheduler link requires its own permission. |
| 2. Report navigation | Financial and operational cards opened generic pages, and Business Review was missing from the catalog. | Complete. Cards open the matching financial section or operational tab. Business Review is available to users with BRM view access. |
| 3. Downloads and email | Only Daily MIS Excel was wired. The email controls called the download handler. | Complete for existing API capabilities. Both MIS cards use the date-based MIS report, which includes daily and month-to-date figures. Excel, PDF, CSV and queued email follow their API permissions. BRM Excel uses an explicit branch and date range. The action controls validate inputs and report failures. |
| 4. Report Center regression verification | The catalog had no tests for permissions, date-range export or email dispatch. | Complete locally. All 26 frontend tests and 20 targeted Laravel tests passed. Laravel listed all five configured report schedules. The production build succeeded with dependency annotation and chunk-size warnings. |
| 5. New reporting capabilities | Financial, operational and clinical cards advertised downloads with no matching export contract. Dedicated monthly-only output, on-demand BRM email and per-card run history also lack a Report Center contract. | Pending product and data definitions. Specify approved measures, export columns and formats, on-demand email recipients, and the audit events that establish generation or delivery. |
| 6. Deployment acceptance | Queuing a report and configuring a schedule do not establish delivery in the deployed environment. | Pending deployed scheduler and queue health, an authorized test mailbox, and comparison of the generated files with approved branch data. |

Financial, operational and clinical cards open the available analytics. The branch and date settings in Report Center apply to its download and email actions. Each report page retains its own filter controls. Schedule labels describe the cadence defined in the application, and Scheduler Status provides the existing recent-run view.
