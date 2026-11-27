# Current Database Audit

## Scope

This audit covers the actual schema created by the existing migrations in the project, and maps each schema area to a redesign classification.

## Confirmed Current Tables

The project already contains these tables via migrations and model usage:

### Core system / tenant infrastructure

- `tenants`
- `hospitals`
- `branches`
- `users`
- `personal_access_tokens`
- `cache`
- `jobs`

### RBAC and access-control

- `permission_groups`
- `permissions`
- `roles`
- `role_permissions`
- `user_roles`
- `role_branches`
- `rbac_audit_logs`
- `user_profiles`
- `user_branches`
- `user_departments`
- `login_logs`
- `password_history`

### Operational / reporting tables

- `bill_items`
- `cashier_collections`
- `package_consumptions`
- `er_admissions`
- `ip_admissions`
- `surgeries`
- `mis_reports`
- `import_logs`
- `audit_logs`
- `kpi_definitions`
- `source_capabilities`

## Table-by-Table Classification

### 1. `tenants`

- Status: Retain concept but redesign
- Purpose: multi-tenant isolation
- Notes: Good concept, necessary for a managed hospital group environment
- Recommended design: keep as root accounting / tenant boundary, but ensure all tenant-owned business objects align to it

### 2. `hospitals`

- Status: Retain concept but redesign
- Purpose: hospital / group container
- Notes: Good concept; should be part of the organization hierarchy
- Recommended design: keep as master organization dimension with relationship to branches

### 3. `branches`

- Status: Retain concept but redesign
- Purpose: operational unit
- Notes: The current design is acceptable as a master table, but raw string branch references in transaction tables need to be removed
- Recommended design: keep as `branches` master; all transactional tables must reference `branch_id`

### 4. `users`

- Status: Retain concept but redesign
- Purpose: account / login / access identity
- Notes: good base account table
- Recommended design: keep but align with RBAC, tenant, branch, and department assignments through normalized pivot tables

### 5. `permission_groups`

- Status: Retain concept, no major change
- Purpose: grouping permissions by function
- Notes: acceptable

### 6. `permissions`

- Status: Retain concept, no major change
- Purpose: RBAC permission catalog
- Notes: acceptable

### 7. `roles`

- Status: Retain concept, no major change
- Purpose: application role model
- Notes: acceptable

### 8. `role_permissions`

- Status: Retain concept, no major change
- Purpose: link roles to permission catalog
- Notes: acceptable

### 9. `user_roles`

- Status: Retain concept, no major change
- Purpose: user-role assignment
- Notes: acceptable

### 10. `role_branches`

- Status: Retain concept but redesign
- Purpose: per-role branch constraints
- Notes: useful, but final model should be clearer and consistent with `user_branches` / `branch_access` rules

### 11. `user_profiles`

- Status: Retain concept
- Purpose: profile and contact detail supplement
- Notes: acceptable as a separate profile table

### 12. `user_branches`

- Status: Retain concept
- Purpose: user branch assignment
- Notes: good structure

### 13. `user_departments`

- Status: Retain concept
- Purpose: user department assignment
- Notes: good structure

### 14. `login_logs`

- Status: Retain concept
- Purpose: login tracking and audit trail
- Notes: acceptable

### 15. `password_history`

- Status: Retain concept
- Purpose: password history
- Notes: acceptable

### 16. `bill_items`

- Status: Replace completely / redesign
- Purpose: billing transaction records
- Notes: this is a flattened source ledger table. It mixes patient, payer, department, doctor, billing category, and financial values in one row. That is workable for imports but not good as the long-term normalized core.
- Final design: move to `bills` + `bill_items` + `bill_adjustments` + `discounts` + `refunds` + `credit_notes`

### 17. `cashier_collections`

- Status: Replace completely / redesign
- Purpose: collection records
- Notes: not the same as revenue; must be separated from bill ledgers
- Final design: `collections`, `collection_details`, `payment_modes`, `collection_allocations`

### 18. `package_consumptions`

- Status: Retain concept but redesign
- Purpose: package usage / package billing tracking
- Notes: paves the way for package revenue and consumption analytics
- Final design: `package_details` + `package_consumptions`

### 19. `er_admissions`

- Status: Retain concept but redesign
- Purpose: emergency visit data
- Notes: should become part of patient visits and visit types rather than a standalone raw table
- Final design: patient visits + emergency visit submodel

### 20. `ip_admissions`

- Status: Retain concept but redesign
- Purpose: inpatient movement and admission tracking
- Notes: should be normalized against patient visits and admissions
- Final design: `patient_visits`, `ip_admissions`, `ip_discharges`, `bed_census`, etc.

### 21. `surgeries`

- Status: Retain concept but redesign
- Purpose: surgery/OT data
- Notes: current model is very wide and includes many surgical operational fields, but it is not normalized around surgery bookings, procedures, and surgeon assignments
- Final design: `surgery_bookings`, `surgery_procedures`, `surgeon_assignments`, `ot_rooms`, `surgery_status_history`

### 22. `mis_reports`

- Status: Replace completely / redesign
- Purpose: summary operational report snapshot
- Notes: summary table is useful as an operational snapshot, but not as a transaction foundation
- Final design: keep only as reporting aggregation or deprecate in favor of reproducible KPIs and summary tables generated from source data

### 23. `import_logs`

- Status: Retain concept but redesign
- Purpose: import status and audit trail
- Notes: good tracking table; should be aligned to `import_batches`, `import_files`, `import_errors`, `source_mappings`

### 24. `audit_logs`

- Status: Retain concept
- Purpose: audit trail
- Notes: good for system event logging

### 25. `kpi_definitions`

- Status: Retain concept but redesign
- Purpose: KPI metadata
- Notes: good concept, but should be aligned with central KPI engine and target definitions

### 26. `source_capabilities`

- Status: Retain concept but redesign
- Purpose: data source capability metadata
- Notes: useful; should fit into `data_sources` / `source_mappings`

## Architectural Problems Summary

### Core problems

- No clear separation between source transactions and derived dashboards
- branch stored as free-form string in key operational tables
- financial transaction data and summary snapshots are mixed
- patient/doctor/service relationships are flattened rather than normalized
- multiple tables hold overlapping revenue and operational facts

### Duplicate / overlapping logic

- `BillItem` revenue and `MisReport` summary both represent revenue-like or operational performance data
- `CashierCollection` and `PackageConsumption` can be modeled as separate financial event types, but must not be confused with revenue
- `Surgery` contains both case-level and outcome-level data and should be split into surgical book, procedure, and status tables

### Redesign recommendation

The project should move to a domain-first model:

- organization/master data
- patient and visit management
- billing and revenue
- collections and outstanding
- surgery and OT
- diagnostics and radiology
- pharmacy
- operational KPIs
- target management
- BRM action tracking
- imports and staging
- analytics summary layer

## Remediation Strategy

1. Preserve the current working codebase as a baseline.
2. Create a clean domain model and ownership map.
3. Add fresh migrations only after final design approval.
4. Rebuild the schema in a development/staging DB.
5. Recreate the model layer and services against the new tables.
6. Reconnect API routes and frontend modules only after validation.

## Safety Gate

This audit intentionally does not perform destructive migration actions. A fresh database rebuild is only valid after:

- backup confirmation,
- environment confirmation,
- target DB approved,
- and explicit authorization to proceed.
