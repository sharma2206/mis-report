# Deploying Business Review

The React entry point is `/business-review`. The thirteen sections share the protected Laravel prefix `/api/v1/business-review`. Existing BRM Excel reports remain at `/brm`. The dashboard reads published local reporting batches. Missing days, unsupported dimensions, missing targets and undefined ratios return null. A published zero remains numeric.

## Release to the reporting application

1. Verify that the Laravel default connection points to the application reporting database. Review and deploy `2026_11_28_000001_create_business_review_tables.php` through the normal migration process. It creates feature-owned tables. The independent tenant/RBAC hardening migration has its own release history.
2. On an existing installation run `php artisan db:seed --class=BusinessReviewPermissionSeeder` to register the additional permissions. Assign them through existing role administration. Viewing uses `brm_report.view`, downloading uses `brm_report.export`, and writes require `manage_targets`, `approve_targets`, `manage_actions` or `verify` under the same module. The incremental seeder preserves role assignments.
3. Build the existing React assets and deploy the Laravel app and its queue worker. Use a shared Laravel cache for export tickets and results. Tickets expire after 15 minutes. Both request and download check the effective user scope. Meeting attachments use the existing private local disk. Compose uses the PHP runtime stage for app, queue and scheduler.
4. For the appropriate tenant, run `php artisan brm:import-pilot-references TENANT_ID` to load the 50 pilot worksheet rows into the reconciliation register. It reads the packaged Phase 1 workbook and keeps earlier reviews on rerun. Its source figures and approvals start empty. Finance supplies targets through the Targets page.

## Publishing a verified day

Use the Reconciliation page to approve effective-dated entity and speciality mappings before publication. Unmapped values remain available as a separate group. A later mapping affects newly published batches. Publish a new revision to restate a closed day.

The following are command forms with placeholders. Each invocation publishes **one complete replacement snapshot for one tenant, branch and business date**. Combine all verified inputs for that day when using several feeds. Prior batches remain available for audit. Keep revision identifiers unique within a day.

```text
php artisan brm:load-day TENANT_ID BRANCH_KEY YYYY-MM-DD REVISION VERIFIER_ID
php artisan brm:load-day TENANT_ID BRANCH_KEY YYYY-MM-DD REVISION VERIFIER_ID --extract=approved-day.json
php artisan brm:load-day TENANT_ID BRANCH_KEY YYYY-MM-DD REVISION VERIFIER_ID --local-contract=approved-contract.json
```

The first form uses the existing `hims` connection and `BRM_HIMS_DAILY_VIEW`. The DBA configures an approved SELECT-only reader and supplies a reporting view that aliases its actual columns into the interface below. No physical HIMS view or source column is assumed. The adapter filters on tenant, branch and date and issues SELECT only.

| Canonical field | Meaning |
|---|---|
| tenant_id, branch, day | Authorized local tenant ID, existing branch key and ISO business date |
| metric, value | Input from `ReviewMetrics::INPUTS` and signed numeric value, up to four decimal places; financial inputs use INR |
| source_record | Opaque trace identifier, unique per metric within the day. Retain the invoice, allocation, receipt or encounter crosswalk in the approved source. |
| entity, speciality, department | Approved source labels; entity and speciality mappings apply as of the event date. Department matches the application's assigned department value. |
| patient_category, revenue_category | Source classifications; use empty fields for unavailable dimensions |

The JSON extract form accepts an array with the same fields. Include explicit numeric zero for a certified zero. Publishing needs a verifier with branch access and the verify permission. A failed import rolls back the complete replacement. Reporting caches use the immutable batch IDs and approved target revision IDs.

The local contract form reads the existing tenant-scoped imported facts. Supply `tenant_id`, `branch`, `day`, `approval_reference` and a list of approved `sources`. The verifier confirms coverage and the local calculation basis for that day.

| Local source | Approved rules required |
|---|---|
| billing | `refund_basis` is `signed` or `positive_magnitude`. Optional `mri_codes` produce billed MRI units. OP volume uses the first eligible bill date per distinct visit ID; missing identifiers or ambiguous attribution stop publication. Confirm historical billing coverage and source line uniqueness. |
| ip, er | Supply `ip_statuses` and/or `er_statuses`. IP may include an `admission_types` mapping to elective/emergency. Conflicting duplicates stop publication. ER attendance and IP admission are separate measures; there is no additive combined encounter total. |
| receipts | `receipt_types` lists eligible signed tender transactions. Invoice allocations and AR ledger entries use the approved HIMS view or extract. |
| surgery | `completed_surgery_statuses` and a certified `case_key` containing admission number and actual surgery start. Optional OT name can distinguish rooms. Cases sharing several procedure rows count once. |

The approved daily feed supplies opening/closing AR balances and traceable settlement components. The AR bridge subtracts applied credit cash, TDS, credit notes and write-offs separately, then adds signed adjustments. Achievement includes applied credit cash and TDS. Supply the owner-approved MRI ARPP denominator explicitly as `mri_arpp_count`. Census and occupancy need complete daily bed-day inputs. Verify additive grain across days and facilities before publishing any denominator.

## Acceptance

The Phase 1 workbook records separate Oragadam trend and specialty controls. The review workflow requires source evidence, a matching scoped calculation and a close-approval reference before accepting a reconciliation. Use the September collections cutoff of 21 September and identify the August group revenue revision. Pilot controls never feed dashboard actuals.

Use a dedicated disposable MySQL instance and an isolated database for the feature suite. The repository's default PHPUnit XML names `mis_reports`. With local test-only environment variables already configured, the focused command is `php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/BusinessReviewTest.php tests/Unit/BusinessReviewMetricsTest.php`. The React tests use `npm test` and the production compilation uses `npm run build`.

## Implementation file manifest

- `app/Console/Commands/ImportBrmReferences.php`
- `app/Console/Commands/LoadBusinessReviewBatch.php`
- `app/Http/Controllers/Api/BusinessReviewController.php`
- `app/Http/Controllers/Api/BusinessReviewExportController.php`
- `app/Http/Controllers/Api/BusinessReviewMappingController.php`
- `app/Http/Controllers/Api/BusinessReviewWorkflowController.php`
- `app/Http/Requests/BusinessReviewRequest.php`
- `app/Http/Resources/BusinessReviewResource.php`
- `app/Jobs/ExportBusinessReview.php`
- `app/Services/BusinessReview/BranchPerformanceService.php`
- `app/Services/BusinessReview/BrmActionService.php`
- `app/Services/BusinessReview/BusinessReviewOverviewService.php`
- `app/Services/BusinessReview/CollectionsAnalyticsService.php`
- `app/Services/BusinessReview/EncounterAnalyticsService.php`
- `app/Services/BusinessReview/GroupRevenueService.php`
- `app/Services/BusinessReview/HimsDailyView.php`
- `app/Services/BusinessReview/MriAnalyticsService.php`
- `app/Services/BusinessReview/OperationalKpiService.php`
- `app/Services/BusinessReview/ReportingReconciliationService.php`
- `app/Services/BusinessReview/ReviewMetrics.php`
- `app/Services/BusinessReview/SpecialityPerformanceService.php`
- `app/Services/BusinessReview/TargetAchievementService.php`
- `app/Services/BusinessReview/VerifiedLocalExtract.php`
- `config/business_review.php`
- `database/migrations/2026_11_28_000001_create_business_review_tables.php`
- `database/seeders/BusinessReviewPermissionSeeder.php`
- `docs/business-review-deployment.md`
- `resources/js/components/business-review/ReviewFilters.jsx`
- `resources/js/components/business-review/ReviewReports.jsx`
- `resources/js/components/business-review/ReviewWorkflows.jsx`
- `resources/js/pages/BusinessReview.jsx`
- `resources/js/test/businessReview.test.jsx`
- `resources/views/exports/business_review.blade.php`
- `routes/business-review.php`
- `tests/Feature/BusinessReviewTest.php`
- `tests/Unit/BusinessReviewMetricsTest.php`
- `compose.yaml`
- `database/seeders/RbacSeeder.php`
- `resources/js/components/layout/Sidebar.jsx`
- `resources/js/routes/index.jsx`
- `routes/api.php`
