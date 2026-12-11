# Import Center gap analysis

Multi-day IP and ER follow-up. The approved Chromepet prefixes are `PH/IP/` and `PH/ER/`. Use Individual Import to preview exact daily impact before confirming. The preview expires after 15 minutes and is tied to the user, tenant, branch, report type, source bytes and current rows. The importer acquires date locks in order and commits the complete file in one transaction. A failing date rolls back the entire file and its success history. Daily history records committed groups. Validation errors and rolled-back dates are reported in the API response. Batch Import continues to use the existing single-day workflow.

Follow-up: signed quantity, BRM MRI sign handling and cashier exception findings are documented in [the change proposal](billing-signed-quantity-fix-report.md). Approval is pending.

Audit dated 30 November 2026. Scope covers the three explicitly named CSVs and the six report import contracts. Sample data was treated as input, and no instructions from data cells were acted on. No application changes were made.

## Workflow

React's `ImportCenter.jsx` uses `ReportCard` for individual files and `DropZone`, `ImportPeriodSelector`, `ValidationPanel` and `FileCard` for batches. Filename detection suggests a type. The scanner suggests a report date. Axios submits multipart files to `POST /api/v1/mis/{branch}/upload-single` or `/upload`. The authenticated route checks tenant, account, password, branch and import permission. The two FormRequests validate CSV extension/MIME, size and a nonfuture date. Batch requires bill and cashier, plus packages for Chromepet. Package consumption is processed only for Chromepet. Real Excel workbooks are outside the current API contract.

`MISController` stages files on private storage and runs `ProcessCsvImportJob` inline or via the queue. The job sets tenant scope, calls `CsvProcessingService` and generates MIS output. The service reads CSVs through Laravel Excel heading-row and chunk readers. Each file replaces one tenant/branch/day slice inside a transaction. The reporting fact and metadata migrations define the six fact tables, `mis_reports` and `import_logs`. Status polling uses `GET /api/v1/mis/{branch}/import-status`, and history uses `GET /api/v1/mis/import-logs`. Rollback deletes a source slice. It does not restore the prior revision.

The selected route branch and authenticated tenant determine storage ownership. Source facility fields are not cross-checked. Report date is a day, even when the UI shows a range. November 2026 falls within April-based FY 2026–27. The CSV upload does not itself create approved BRM snapshots. BRM has separate source coverage and verified local extract/read-only HIMS contracts.

## Priorities before sign-off

1. **Critical — preserve valid refund lines.** Confirm signed quantity semantics with Finance and adjust the billing schema and importer together. Retest all 85 negative quantities without converting signed units to positive. Keep failure responses and import logs free of raw SQL bindings and patient identifiers.
2. **High — prove source identity and scope.** Approve facility-to-branch mappings and aliases. Reject branch mismatches before replacement. Publish per-type templates, explicit required fields and a header/column mapping preview. Align the UI period controls with the supported single-day contract.
3. **High — validate records before touching the current slice.** Check field count, signed decimals, date syntax, status codes and required identifiers. Report file and row number with a safe rejection reason. Distinguish malformed rows from deliberate exclusions and retain successful/rejected counts.
4. **High — define source keys and safe reimport.** Detect exact repeats and key collisions while preserving legitimate multi-line bills, split tenders and multiple surgery procedures. Keep a batch ID, checksum and prior revision. Make rollback restore the replaced slice and record who approved it.
5. **High — verify report coverage independently.** Reconcile approved signed billing and receipts with Finance, confirm package reclassification and specialty mappings, and establish approved source coverage before showing combined totals.
6. **Medium — track exact jobs.** Poll by upload identifier rather than latest source type. Report mixed outcomes per file, worker failure and timeout separately. Prefer a queue health indicator for queued deployments.
