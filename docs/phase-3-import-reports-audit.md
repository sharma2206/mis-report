# Phase 3 – Import Center and Reports Audit

**Audit date:** 2026-12-01

## Routes

| Route                        | React page       | API dependency                                                | Permission                                         |
| ---------------------------- | ---------------- | ------------------------------------------------------------- | -------------------------------------------------- |
| `/import`                    | `ImportCenter`   | Import status, upload, admission range, import logs, rollback | `import_center.view/import`                        |
| `/reports`                   | `ReportCenter`   | Navigation/catalog plus report-specific exports               | `report_center.view`                               |
| `/mis`                       | `MISReport`      | MIS show/export endpoints                                     | `mis_report.view/export/print`                     |
| `/brm`                       | `BRMReport`      | Doctor performance, department revenue, BRM export            | `brm_report.view/export`                           |
| `/business-review/:section?` | `BusinessReview` | Business Review reports, exports, evidence, workflows         | `brm_report.view` and section-specific permissions |

## Supported imports

- Bill Items: `bill_file`
- Cashier Collection: `cashier_file`
- IP Admission: `ip_file`, supports single-day and multi-day replacement workflow
- ER Admission: `er_file`, supports single-day and multi-day replacement workflow
- Surgery Detail: `surgery_file`
- Package Consumption: `package_file`

Batch mode supports CSV auto-detection and manual date range override. Individual mode supports direct card uploads. The hospital branch is manually selected from authorized branch data; frontend never infers a location.

## Existing import APIs

- `GET /api/v1/mis/{branch}/import-status`
- `POST /api/v1/mis/{branch}/upload`
- `POST /api/v1/mis/{branch}/upload-single`
- `POST /api/v1/mis/{branch}/admission-range`
- `GET /api/v1/mis/import-logs`
- `DELETE /api/v1/mis/import-logs/{id}`

The admission-range API provides a preview using encrypted, short-lived approval identity and existing database counts. Confirmation verifies file identity, branch/type, affected dates and unchanged database snapshots before transactionally replacing each date.

## Import history

Import history is sourced from `import_logs` and exposes pagination metadata, status, row counts, branch, reporting period, uploader and rollback state. Rollback requires branch authorization explicitly because its route has no branch segment.

## Existing validation

CSV and text/csv file validation is enforced by Laravel. The frontend scans dates and file headings and shows per-file validation issues. The backend IP/ER range reader rejects invalid rows, duplicate admission numbers and branch/report mismatches.

## Report inventory

- MIS daily and MTD reporting
- BRM doctor-wise and department revenue reporting
- Business Review: overview, revenue, targets, branches, specialities, IP, OP, ER, operational KPIs, MRI, collections, reconciliation and actions
- Financial, operational, clinical and scheduled report cards in Report Center
- Excel, PDF and CSV MIS exports where authorized
- BRM Excel export
- Business Review asynchronous Excel/PDF exports

## Security constraints

Branch and tenant middleware protect import/report routes. Multi-branch report requests are backend-validated. The import range workflow additionally validates tenant context and branch/report header mapping. No frontend branch value bypasses middleware.

## Redesign scope

- Import Center shell, summary cards, category organization and responsive workflow panels
- Import history drawer and server-paginated history presentation
- Date-wise replacement preview shared as a reusable component
- Report Center header, search/filter toolbar and report cards
- MIS and report detail headers using shared page layout conventions
- Existing report catalog and routes are preserved; no unsupported report is invented
