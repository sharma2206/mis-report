# HIMS MIS Database Architecture

## Scope and safety boundary

This repository owns identity/RBAC, tenant configuration, audit/security events, import metadata, reporting facts, KPI definitions and report snapshots. The external operational HIMS database remains a separate `hims` connection and is never migrated by this application. Its deployment account must have database-enforced `SELECT` privileges only.

The six ordered `0001_*` files in `database/migrations` define framework, organization, authentication, RBAC, reporting facts and reporting metadata tables with Laravel Blueprint. The dated tenant/RBAC migration runs last.

## Dependency map

```mermaid
erDiagram
    TENANTS ||--o{ HOSPITALS : owns
    TENANTS ||--o{ BRANCHES : owns
    HOSPITALS ||--o{ BRANCHES : contains
    TENANTS ||--o{ DEPARTMENTS : owns
    BRANCHES ||--o{ DEPARTMENTS : scopes
    TENANTS ||--o{ USERS : owns
    USERS ||--o| USER_PROFILES : has
    USERS ||--o{ USER_BRANCHES : assigned
    BRANCHES ||--o{ USER_BRANCHES : grants
    USERS ||--o{ USER_DEPARTMENTS : assigned
    DEPARTMENTS ||--o{ USER_DEPARTMENTS : grants
    USERS }o--o{ ROLES : user_roles
    ROLES }o--o{ PERMISSIONS : role_permissions
    PERMISSION_GROUPS ||--o{ PERMISSIONS : groups
    ROLES ||--o{ ROLE_BRANCHES : restricted
    BRANCHES ||--o{ ROLE_BRANCHES : scopes
    USERS ||--o{ LOGIN_LOGS : produces
    USERS ||--o{ PASSWORD_HISTORY : owns
    TENANTS ||--o{ AUDIT_LOGS : records
    TENANTS ||--o{ RBAC_AUDIT_LOGS : records
    TENANTS ||--o{ BILL_ITEMS : reports
    TENANTS ||--o{ CASHIER_COLLECTIONS : reports
    TENANTS ||--o{ IP_ADMISSIONS : reports
    TENANTS ||--o{ ER_ADMISSIONS : reports
    TENANTS ||--o{ SURGERIES : reports
    TENANTS ||--o{ PACKAGE_CONSUMPTIONS : reports
    TENANTS ||--o{ IMPORT_LOGS : tracks
    TENANTS ||--o{ MIS_REPORTS : snapshots
    TENANTS ||--o{ KPI_DEFINITIONS : configures
```

## Table inventory

| Module | Tables | Ownership and purpose |
|---|---|---|
| Organization | `tenants`, `hospitals`, `branches`, `departments` | Tenant root, hospital hierarchy, branch and department masters. Branch keys are unique per tenant; department codes are unique per tenant/branch. |
| Authentication | `users`, `user_profiles`, `password_reset_tokens`, `password_history`, `sessions`, `personal_access_tokens`, `login_logs` | Accounts, secure recovery/history, Sanctum tokens and security events. User email, employee ID and employee code are tenant-unique. |
| RBAC | `permission_groups`, `permissions`, `roles`, `role_permissions`, `user_roles`, `role_branches`, `user_branches`, `user_departments`, `rbac_audit_logs` | Explicit permissions and time-bounded assignments. No legacy role-string or wildcard permission grants are evaluated. |
| Reporting facts | `bill_items`, `cashier_collections`, `package_consumptions`, `er_admissions`, `ip_admissions`, `surgeries` | Tenant-owned imported reporting facts retained because current MIS calculations query them directly. They are not the external HIMS source of truth. |
| Reporting metadata | `mis_reports`, `import_logs`, `kpi_definitions`, `source_capabilities`, `data_quality_snapshots`, `audit_logs` | Derived snapshots, import lifecycle, KPI catalog, source capability/quality and immutable application audit events. |
| Infrastructure | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` | Laravel runtime infrastructure. |

The authoritative column, type, key and index definitions are the executable baseline itself. Important security constraints added after that baseline are:

- `users`: unique `(tenant_id,email)`, `(tenant_id,employee_id)`, `(tenant_id,employee_code)`.
- `departments`: foreign keys to tenant and optional branch; unique `(tenant_id,branch_id,code)`.
- `user_branches`: tenant/branch foreign keys, assigner, assignment/expiry timestamps and unique `(user_id,branch_id)`.
- `user_departments`: tenant/department foreign keys, assigner, assignment/expiry timestamps and unique `(user_id,department_id)`.
- `role_branches`: tenant/branch foreign keys and unique `(role_id,branch_id)`.
- `login_logs` and `rbac_audit_logs`: mandatory tenant ownership with `(tenant_id,created_at)` indexes.
- `roles` and `permissions`: explicit `guard_name`; permission slugs and module/action pairs are unique.

## Authentication and RBAC rules

- `/auth/me` and logout remain Sanctum-protected; HTTP 401 means no authenticated identity and HTTP 403 means an authenticated identity lacks permission or is disabled.
- `HasRoles` loads only active roles whose `user_roles.expires_at` is null or current.
- Permission checks require exact permission slugs. `*`, `module.*`, legacy `users.role` aliases and administrator string bypasses are not honored.
- `system_administrator` receives every seeded permission as explicit `role_permissions` rows, including `system.admin` and `branch.global_access`.
- Branch access is the intersection of direct user assignments and role branch restrictions. Department assignments are tenant-owned and may expire.
- Permission cache keys include tenant and user IDs and are invalidated after assignment changes.

## Seed architecture

Seeders are idempotent and ordered:

1. `TenantSeeder`
2. `HospitalBranchSeeder`
3. `KpiDefinitionSeeder`
4. `RbacSeeder`
5. `DevelopmentAdminSeeder`

`DevelopmentAdminSeeder` creates nothing unless both `INITIAL_ADMIN_EMAIL` and `INITIAL_ADMIN_PASSWORD` are explicitly supplied. There is no source-controlled email/password pair and passwords shorter than 14 characters are rejected.

## Installation, rollback and recovery

Use the dashboard MySQL connection and an empty database for initial installation.

```powershell
php artisan config:clear
php artisan migrate --force
php artisan db:seed --force
php artisan migrate:status
```

For a confirmed disposable development database only:

```powershell
php artisan migrate:fresh --seed --force
```

The forward migration has a verified reversible `down()` implementation:

```powershell
php artisan migrate:rollback --step=1 --force
php artisan migrate --force
```

For an installation with an older migration ledger, compare its schema and reconcile migration history on a restored copy before deployment. Running the new create-table migrations directly against existing tables will fail.

## Verification evidence

Executed on MySQL 8.4.3 on 2026-11-27:

- Empty database baseline load and forward migration: PASS.
- Seeder execution, including safe no-credential admin skip: PASS.
- Rollback of the hardening migration followed by re-migration: PASS.
- Backend suite on MySQL: **95 passed, 223 assertions, 0 failed, 0 skipped**.
- Frontend authentication tests: **5 passed, 0 failed**.
- Vite production build: PASS.

The ECharts production chunk remains approximately 1.146 MB and is a frontend performance concern, not a schema correctness failure. Clean-checkout Docker execution was not repeated because Docker is unavailable on this workstation.

## Obsolete migration set

The six module migrations supersede the historical create/alter chain. Git history retains the original files. Add each future schema change with `php artisan make:migration` and apply it with `php artisan migrate`.
