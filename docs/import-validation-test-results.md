# Import validation test results

Follow-up read-only profiling identified all 28 cashier width exceptions at logical records 316–343, counting the header as record 1. Four repeated records are within that tail. The [change proposal](billing-signed-quantity-fix-report.md) includes the exact record pairs and post-approval test criteria. The earlier run below is historical.

Actual CSVs were passed through `CsvProcessingService` with the real import classes and MySQL schema in `mis_reports_testing`. A database-name guard preceded the transaction. The audit forced the Chromepet branch and 28 November 2026 based on the processing contract, pending operational confirmation of facility ownership. The test transaction was rolled back. The samples did not traverse the browser or multipart endpoint. Separate automated feature tests exercised the endpoint with fixtures.

| Source | Source records | Before | First run | Identical replay | Final test count before rollback |
|---|---:|---:|---|---|---:|
| Bill items | 2,541 | 0 | 0 inserted, MySQL 1264 on quantity | Same failure, 0 inserted | 0 |
| Cashier | 342 | 0 | 314 inserted, 28 skipped, 0 logged errors | 314 deleted and 314 inserted | 314 |
| Package | 509 | 0 | 509 inserted, 0 skipped, 0 errors | 509 deleted and 509 inserted | 509 |

Billing logged one file error, rather than 2,541 per-row dispositions. Cashier had 28 source records with a field count differing from the header. Their count matches the skipped count, but row-level reasons were not logged and a one-to-one match was not established. Four exact repeated cashier records were detected in the source profile. Replay stability alone does not establish within-file deduplication. No exact repeated records were detected in the other two files.

`php artisan test --filter='QueuedImportTest|BusinessReviewTest|BranchAuthTest' --compact` passed 22 tests and 122 assertions. The following combines observed results with explicitly marked gaps.

| Scenario | Evidence |
|---|---|
| Valid CSV upload | Synthetic one-row Bill Items endpoint test passed and asserted persisted zero net on a valid bill. Separate real-file service trace shown above. |
| Excel upload | Not executed. FormRequests require CSV extension and MIME class. Laravel Excel is the parser library, not an indication of workbook acceptance. |
| Missing required columns | Not executed separately. Request rules validate files rather than a complete heading schema. |
| Extra columns | Actual cashier and package files contained many unmapped columns and inserted rows at service level. See mapping register. |
| Empty file | Not executed separately. Service checks header-only/no data before replacement. |
| Duplicate file and reimport | Actual replay results above. Source slice count stayed constant for cashier and packages. |
| Duplicate rows within a file | Four repeated cashier records at source level. Retention of those specific repeats was not checked. |
| Invalid date | Existing endpoint test made an invalid replacement attempt, returned 422 and verified the previous bill remained. |
| Invalid numeric | No injected malformed amount run. Casts in importers can coerce bad values, which requires a separate test. |
| Negative amount/refund | Actual billing failed on quantity. Cashier signed amount and package signed service amount persisted, with net controls in the reconciliation. |
| Missing UHID or visit ID | Three blank cashier Visit Id fields on structurally conforming records. No injected missing-identifier test or row-level persistence check. |
| Incorrect branch | Existing branch authorization suite passed including cross-tenant denial. Wrong source facility under an otherwise permitted branch was not dynamically tested. |
| Incorrect reporting period | Single-day assertions were inspected. Separate valid-date/wrong-day upload was not run. |
| Partial batch failure | A failed bill and successful sibling inputs were observed in separate file runs. A mixed-outcome multipart request was not exercised. |

The queue test fakes the worker. It confirms acceptance and processing-log creation, not worker execution. Real sample history display, browser polling and rejected-row detail remain unverified.
