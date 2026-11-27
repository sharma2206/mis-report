# Database Redesign

## Design Principles

1. Source transactions must be authoritative.
2. Summaries and KPIs must be reproducible.
3. Branch, department, specialty, payer, patient, and doctor dimensions must be normalized.
4. Financial values must use decimal columns.
5. Import staging must exist before final transactions.
6. No dashboard KPI should be stored in a business transaction table unless absolutely necessary.
7. A single KPI engine should define formulas and logic.

## Proposed Logical Modules

### A. Organization and Master Data

#### Tables

- `organizations`
- `tenants`
- `hospitals`
- `branches`
- `departments`
- `specialties`
- `doctors`
- `employees`
- `services`
- `service_categories`
- `payers`
- `financial_years`
- `reporting_periods`
- `targets`
- `target_categories`

#### Design rules

- `branches` must be a proper master table keyed by `branch_id`.
- `doctors` must be normalized and mapped across specialties and departments.
- `services` and `service_categories` must be used by billing, diagnostics, and pharmacy modules.
- `targets` must remain separate from actual financial transactions.

### B. Patient and Visit Management

#### Tables

- `patients`
- `patient_visits`
- `op_visits`
- `ip_admissions`
- `ip_discharges`
- `emergency_visits`
- `patient_referrals`

#### Business rules

- Patient must be unique by tenant + MRN / UHID + source.
- Visit records should be connected to patient and branch.
- OP / IP / ER records should be subtypes of visit episodes, not duplicated patient copies.

### C. Billing and Revenue

#### Tables

- `bills`
- `bill_items`
- `billing_categories`
- `billing_adjustments`
- `discounts`
- `refunds`
- `credit_notes`
- `package_details`
- `package_consumptions`

#### Core rule

Gross revenue, net revenue, discounts, refunds, and adjustments must be clearly separated.

### D. Collections and Outstanding

#### Tables

- `collections`
- `collection_details`
- `payment_modes`
- `outstanding_invoices`
- `payer_accounts`
- `collection_allocations`

#### Core rule

Collections are cash / payment events and must not be treated as direct revenue without reconciliation.

### E. Surgery and OT Analytics

#### Tables

- `surgery_bookings`
- `surgery_procedures`
- `surgery_details`
- `surgeon_assignments`
- `ot_rooms`
- `surgery_status_history`

#### Business rules

- Each surgery is a booking / case, with one or more procedures and surgeries / event status history.
- Surgeon assignments must be modeled separately for doctor-wise analytics.

### F. Diagnostics and Radiology

#### Tables

- `diagnostic_orders`
- `diagnostic_order_items`
- `diagnostic_services`
- `diagnostic_results`
- `radiology_orders`
- `imaging_categories`

#### Business rules

- Diagnostic types should be service-based and branch-aware.
- Branch and OP/IP split must come from visit context, not from duplicated field copies.

### G. Pharmacy

#### Tables

- `pharmacy_sales`
- `pharmacy_sale_items`
- `pharmacy_returns`
- `pharmacy_categories`

#### Business rules

- Pharmacy revenue must be classified consistently with approved finance rules.

### H. Hospital Operational KPIs

#### Tables

- `beds`
- `bed_categories`
- `bed_occupancy`
- `bed_census`
- `admission_movements`
- `discharge_movements`

#### Business rules

- Occupancy, ALOS, ARPOB, and average census should be derived from transactional and census sources, not duplicated across every table.

### I. Targets and Performance

#### Tables

- `targets`
- `target_allocations`
- `target_revisions`
- `target_approvals`
- `target_history`

#### Business rules

- targets must support organization, branch, specialty, doctor, and service views
- monthly/quarterly/financial year dimensions must be explicit
- manual and import inputs must be validated before consumption

### J. Integration and Import Management

#### Tables

- `data_sources`
- `source_mappings`
- `import_batches`
- `import_files`
- `import_errors`
- `sync_logs`
- `reconciliation_records`

#### Business rules

- Source data must be staged first.
- Final transaction tables only receive validated rows.
- Every import must include source batch and audit metadata.

### K. BRM Meeting and Action Tracking

#### Tables

- `brm_meetings`
- `brm_agenda_items`
- `brm_action_items`
- `brm_action_updates`
- `brm_comments`
- `brm_attachments`
- `brm_action_status_history`

#### Business rules

- BRM actions are operational governance records and must not mix with financial transactions.
- Each action must identify meeting, department, owner, due date, and status.

### L. Analytics and Summary Tables

#### Tables

- `daily_branch_performance`
- `monthly_branch_performance`
- `monthly_specialty_performance`
- `monthly_doctor_performance`
- `monthly_revenue`
- `monthly_collections`
- `monthly_op_ip_performance`
- `monthly_surgery_performance`
- `monthly_hospital_kpis`

#### Design rule

Only the minimal summary tables required for performance reporting should be materialized. The majority of KPIs should be derived from validated source transactions.

## Mermaid ER Diagram

```mermaid
erDiagram
    TENANT ||--o{ HOSPITAL : owns
    TENANT ||--o{ BRANCH : owns
    HOSPITAL ||--o{ BRANCH : contains
    BRANCH ||--o{ DEPARTMENT : has
    DEPARTMENT ||--o{ SPECIALTY : includes
    SPECIALTY ||--o{ DOCTOR : anchors
    BRANCH ||--o{ PATIENT_VISIT : serves
    PATIENT ||--o{ PATIENT_VISIT : has
    PATIENT_VISIT ||--o{ OP_VISIT : subtype
    PATIENT_VISIT ||--o{ IP_ADMISSION : subtype
    PATIENT_VISIT ||--o{ EMERGENCY_VISIT : subtype

    PATIENT ||--o{ BILL : receives
    BILL ||--o{ BILL_ITEM : contains
    BILL_ITEM }o--|| SERVICE : maps
    BILL_ITEM }o--|| PAYER : uses
    BILL_ITEM }o--|| DOCTOR : treats
    BILL ||--o{ DISCOUNT : has
    BILL ||--o{ REFUND : has
    BILL ||--o{ CREDIT_NOTE : has

    BRANCH ||--o{ COLLECTION : records
    COLLECTION ||--o{ COLLECTION_DETAIL : items
    PAYMENT_MODE ||--o{ COLLECTION_DETAIL : type
    PAYER ||--o{ PAYER_ACCOUNT : has

    BRANCH ||--o{ SURGERY_BOOKING : has
    SURGERY_BOOKING ||--o{ SURGERY_PROCEDURE : includes
    DOCTOR ||--o{ SURGEON_ASSIGNMENT : assigned
    OT_ROOM ||--o{ SURGERY_BOOKING : uses

    BRANCH ||--o{ DIAGNOSTIC_ORDER : serves
    DIAGNOSTIC_ORDER ||--o{ DIAGNOSTIC_ORDER_ITEM : contains
    DIAGNOSTIC_SERVICE ||--o{ DIAGNOSTIC_ORDER_ITEM : catalog

    BRANCH ||--o{ PHARMACY_SALE : serves
    PHARMACY_SALE ||--o{ PHARMACY_SALE_ITEM : includes

    BRANCH ||--o{ TARGET : targets
    TARGET ||--o{ TARGET_ALLOCATION : splits
    TARGET ||--o{ TARGET_HISTORY : tracks

    BRANCH ||--o{ BRM_MEETING : hosts
    BRM_MEETING ||--o{ BRM_ACTION_ITEM : contains
    BRM_ACTION_ITEM ||--o{ BRM_ACTION_UPDATE : logs
    BRM_ACTION_ITEM ||--o{ BRM_COMMENT : has
```

## Classification of Existing Tables to New Design

| Existing Table         | Classification              | Replacement / Action                                              |
| ---------------------- | --------------------------- | ----------------------------------------------------------------- |
| `bill_items`           | Replace completely          | `bills` + `bill_items` + adjustments + discounts + refunds        |
| `cashier_collections`  | Replace completely          | `collections` + `collection_details`                              |
| `package_consumptions` | Retain concept but redesign | `package_details` + `package_consumptions`                        |
| `er_admissions`        | Retain concept but redesign | patient/stay subtype under visit model                            |
| `ip_admissions`        | Retain concept but redesign | `patient_visits` + `ip_admissions` + `ip_discharges`              |
| `surgeries`            | Replace completely          | `surgery_bookings` + `surgery_procedures` + `surgeon_assignments` |
| `mis_reports`          | Replace completely          | summary tables generated from validated transactions              |
| `import_logs`          | Retain concept but redesign | `import_batches` + `import_files` + `import_errors`               |
| `kpi_definitions`      | Retain concept              | align with central KPI engine                                     |
| `source_capabilities`  | Retain concept              | align with `data_sources` and source mappings                     |

## Business Rules to Enforce

- A patient appears once per tenant / MRN lifecycle context.
- A visit belongs to exactly one patient and one branch.
- Finance tables must never be used as dashboards without reconciliation.
- Collections and revenue are separate concepts.
- Branch access must be enforced at API level and in every report query.
- Summary tables must be reproducible.

## Redesign Notes

This document defines the target model. The actual migration rebuild is intentionally not executed here without explicit approval.

The final implementation should be implemented as a fresh migration set in a controlled development or staging database only.
