# Implementation Plan

## Phase 0 — Safety gate

- [ ] Confirm environment: local dev / staging / production
- [ ] Confirm active DB name and connection
- [ ] Create full DB backup
- [ ] Ensure project is not running against production without approval
- [ ] Document the scope and expected data preservation strategy

## Phase 1 — Audit and baseline review

- [x] Inspect existing models, routes, services, migrations, and frontend files
- [x] Document the current schema and its main weaknesses
- [x] Capture the feature footprint and current modules
- [x] Produce the required audit docs

## Phase 2 — Redesign the database architecture

- [ ] Finalize the normalized entity model
- [ ] Confirm table modules: organization, patient, billing, collections, Surgery, diagnostics, pharmacy, targets, imports, BRM, analytics
- [ ] Validate relationships and ownership responsibilities
- [ ] Define formulas and KPI derivation rules
- [ ] Prepare a final ER diagram and schema list

## Phase 3 — Fresh migration rebuild

- [ ] Remove obsolete migration set or archive it for evidence
- [ ] Create a clean, ordered migration sequence
- [ ] Build schemas for the target normalized domain model
- [ ] Add indexes, unique constraints, FKs, and soft-deletion rules only where justified
- [ ] Recreate seeders for static master data
- [ ] Recreate factories for test coverage

## Phase 4 — Model and relationship rebuild

- [ ] Rebuild Eloquent models for the new schema
- [ ] Add relationships for tenants, branches, patients, bills, collections, surgeries, diagnostics, pharmacy, targets, BRM entities
- [ ] Ensure any legacy model references are gradually removed or updated

## Phase 5 — Service and repository layer rebuild

- [ ] Replace ad hoc KPI logic with centralized KPI engine
- [ ] Rebuild repository service boundaries
- [ ] Add DTOs for dashboard data flows
- [ ] Keep formulas in one place and document the reporting basis

## Phase 6 — API rebuild

- [ ] Add versioned dashboard endpoints
- [ ] Add request validation and authorization policies
- [ ] Rebuild branch and permission filters
- [ ] Standardize response envelope format
- [ ] Ensure 401 / 403 / 422 behaviors match the new security model

## Phase 7 — Frontend rebuild

- [ ] Reorganize modules under feature folders
- [ ] Rebuild dashboard pages for executive, revenue, branch, specialty, OP, IP, surgery, collections, diagnostics, and BRM
- [ ] Use centralized API services
- [ ] Add shared filters and KPI card patterns
- [ ] Provide loading, empty, and error states

## Phase 8 — Imports and staging workflow

- [ ] Build import batch and file tracking tables
- [ ] Create source mapping and validation layer
- [ ] Reject invalid data before loading into final transactional tables
- [ ] Add reconciliation and exception handling

## Phase 9 — KPI validation and reconciliation

- [ ] Validate all KPI formulas against approved definitions
- [ ] Identify zero-denominator edge cases
- [ ] Compare dashboard totals with BRM report values
- [ ] Create a reconciliation matrix with source vs dashboard numbers

## Phase 10 — Automated tests and QA

- [ ] Model relationship tests
- [ ] Foreign-key integrity tests
- [ ] Import validation tests
- [ ] Revenue and collections calculation tests
- [ ] Occupancy, ALOS, and ARPOB tests
- [ ] Permission and branch access tests
- [ ] API response tests

## Phase 11 — Final documentation and handoff

- [ ] Developer guide
- [ ] Installation guide
- [ ] Migration and backup / recovery guide
- [ ] Deployment guide
- [ ] BRM reconciliation report
- [ ] Known limitations and unresolved formula ambiguities

## Controlled Agreement Gate Before Destructive Work

The following must be completed before any `migrate:fresh` or destructive DB action:

1. A database backup is taken.
2. The active database name and environment are confirmed.
3. The target environment is confirmed as safe for rebuild.
4. A preservation strategy is prepared for any production data.
5. The design documents are reviewed and approved.
6. The destructive migration phase is explicitly approved.

## Important Rule

Do not execute a destructive reset against production or a live shared database. Only perform fresh rebuilds in a controlled dev or staging environment.

## Future Implementation Notes

This repository currently has a functioning foundation but a non-ideal schema. The redesign should be executed in controlled, modular stages rather than in a single uncontrolled implementation pass.

The chart and drilldown route architecture already provides a natural target for the future API layer, but the schema underneath must first be normalized.
