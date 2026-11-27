# Project Audit

## Executive Summary

This project already contains a substantial Laravel + React MIS and analytics skeleton. The codebase has working routing, auth, RBAC, branch access middleware, KPI calculation services, import flows, and dashboard pages. However, the current database design is not aligned to a proper hospital MIS / BRM architecture and contains several design issues that should be corrected before any broader rebuild.

This audit is a design and architecture review. It does not approve destructive database reset or migration recreation without explicit approval and a backup / target-environment confirmation.

## Scope Reviewed

### Backend

- Laravel routes in `routes/api.php`
- API controllers under `app/Http/Controllers/Api/`
- Eloquent models under `app/Models/`
- Services and repositories under `app/Services/` and `app/Repositories/`
- Migrations under `database/migrations/`
- RBAC and auth logic under `app/Models/Traits/` and middleware

### Frontend

- React app under `resources/js/`
- Pages under `resources/js/pages/`
- Components under `resources/js/components/`
- API integrations in `resources/js/services/api.js`

### Observed stack

- Laravel app with Sanctum, RBAC tables, and tenant-aware patterns
- React 19, Vite, React Query, Axios, ECharts/Recharts, Tailwind
- Existing dashboard modules for operational, financial, surgery, BRM, import center, user/admin and analytics routes

## Key Findings

### 1. The schema is built around reporting exports, not normalized hospital entities

The current operational models (`BillItem`, `CashierCollection`, `PackageConsumption`, `ErAdmission`, `IpAdmission`, `Surgery`, `MisReport`) store many flattened fields such as branch, department, doctor, payer, billing category, and demographic values directly in one row.

This is useful for import compatibility and quick reporting, but it creates:

- repeated patient/doctor/department data
- duplicate concept storage across multiple tables
- weak referential integrity
- difficult reconciliation and analytics across modules
- drift between source transactions and derived summaries

### 2. Branch is treated as a string key in many tables

Several models still use raw branch strings instead of a proper `branch_id` foreign key. That means branch logic is distributed across multiple tables and not normalized.

Examples:

- `BillItem::branch`
- `CashierCollection::branch`
- `Surgery::branch`
- `MisReport::branch`
- `ImportLog::branch`

This should be replaced with normalized branch master data and foreign key references.

### 3. KPI logic is duplicated and spread across multiple services

The project already has a centralized pattern in `DashboardKpiService` and `AnalyticsService`, but there are still multiple places where logic is repeated conceptually:

- billing total revenue
- cash collection
- pharmacy/package revenue
- OP/IP counts
- surgery counts
- occupancy calculations

This is acceptable as a transitional layer, but the final architecture should have one centralized KPI engine and no business logic duplicated across controllers or summary tables.

### 4. A lot of reporting data is stored as summary materialized data

`MisReport` is a good example of a reporting summary table that stores aggregated operational values such as occupancy, surgery counts, and admissions. It is useful for snapshot reporting, but it must not become the primary source of truth.

The correct design is:

- transactional source tables for actual hospital operations
- a controllable aggregation layer for reporting
- reproducible calculations from valid transactions

### 5. RBAC and tenant design are stronger than the core business model

The project already includes good security scaffolding:

- tenant tables
- branch access checks
- RBAC tables and permissions
- user branch / user department assignments

This is a strong foundation. The issue is that the underlying hospital/financial data model is not yet architected to fully support the multi-branch / multi-specialty business model.

### 6. Frontend is already organized around dashboards and modules

The React app is not empty; it already contains:

- dashboard pages
- branch comparisons
- surgery analytics
- user management
- import center
- BRM pages
- analytics routes and services

This is a good start. The main issue is not the presence of frontend pages but the absence of a clean modular architecture aligned to the redesigned domain model.

## High-Priority Issues to Resolve in the Redesign

1. Replace raw string-based branch references with normalized branch master data.
2. Separate transactional source data from derived KPI and summary data.
3. Remove duplicate or overlapping business concepts across `bill_items`, `collections`, `mis_reports`, and summary exports.
4. Normalize patient, doctor, department, service, payer, and surgery entities.
5. Rebuild import flow to use staging + validation before final transaction writes.
6. Centralize KPI formulas and keep a single authoritative calculation engine.
7. Keep BRM meeting/action tracking separate from operational and financial data while allowing filtered analytics.

## Current System Strengths

- Good route segmentation and tenancy middleware
- RBAC access control and permissions tables present
- Strong import API structure already exists
- KPI services already exist and can be refactored into a design-ready engine
- Frontend already has dashboard modules and charting libraries

## Decision

The current project is not a clean healthcare data model yet, but it is not a dead project. It contains enough working structure to be redesigned properly.

The recommended next action is:

- keep the codebase as a controlled working application,
- produce the design documents below,
- then, only after explicit approval, perform the destructive schema rebuild in a confirmed dev/staging database.

## Documented Deliverables

This repository should contain the following design docs before any destructive migration reset:

- `PROJECT_AUDIT.md`
- `CURRENT_DATABASE_AUDIT.md`
- `DATABASE_REDESIGN.md`
- `IMPLEMENTATION_PLAN.md`

## Safety Note

No migration reset, `migrate:fresh`, table deletion, or destructive schema operation should be performed until:

- a database backup is taken,
- the active database and environment are confirmed,
- the target database is confirmed as development/staging,
- and explicit approval is received.
