# Dashboard Database Implementation

## Safety boundary

The Laravel default connection is the dashboard application database. The
`hims` connection is reserved for reads from the operational HIMS database and
must be provisioned with database-level `SELECT` grants only. Application
migrations must always run against the default dashboard connection.

No production database was reset or backed up during this repository change:
production credentials and an approved backup destination were not supplied.
Before deployment, a database administrator must take and verify a backup.

## Current application-owned data

The dashboard stores authentication/RBAC, tenant and branch configuration,
audit/login history, import metadata, KPI metadata, cached MIS summaries, and
approved imported reporting facts. Imported fact tables are not the source of
truth for HIMS operations; they are dashboard reporting/cache data with tenant,
branch, import, and soft-delete controls.

Operational patient, registration, billing, pharmacy, laboratory, and clinical
tables remain outside the dashboard connection. The speculative November 2026
multi-table migrations that duplicated those HIMS domains were removed from the
active migration path because they collided with existing application tables
and violated the database boundary.

## Existing-to-current mapping

| Legacy/dashboard concept | Current application table | Treatment |
| --- | --- | --- |
| Account and branch role fields | `users`, RBAC pivot tables | Retained for compatibility; RBAC wins when assigned |
| Bill export rows | `bill_items` | Approved reporting fact/cache |
| Cashier export rows | `cashier_collections` | Approved reporting fact/cache |
| IP/ER/surgery exports | matching import fact tables | Approved reporting fact/cache |
| MIS daily snapshot | `mis_reports` | Reproducible dashboard summary |
| Import history | `import_logs` | Dashboard audit metadata |
| HIMS operational entities | `hims` read-only connection | Never migrated by this application |

## Environment setup

Create a dedicated empty dashboard database and a dedicated HIMS reader. Copy
`.env.example`, set the `DB_*`, `HIMS_DB_*`, and initial administrator values,
then run:

```bash
php artisan config:clear
php artisan migrate --force
php artisan db:seed --force
php artisan migrate:status
```

The initial password must be at least 14 characters and is read from
`INITIAL_ADMIN_PASSWORD`; no default password is embedded in source control.

## Rollback and rebuild

On a disposable development database only:

```bash
php artisan migrate:rollback --step=1
php artisan migrate
php artisan migrate:fresh --seed
```

Never run `migrate:fresh` against production or the `hims` connection.

## Backup and restore runbook (MySQL/MariaDB)

Use credentials supplied through the organization's secret manager, not inline
shell arguments. A database administrator should:

1. Put the dashboard in maintenance mode and stop workers.
2. Create a consistent dump of the dashboard database, including routines and
   triggers where applicable.
3. Restore the dump into an isolated verification database.
4. Compare table counts and critical RBAC/configuration counts.
5. Run smoke tests against the restored database before approving deployment.

The HIMS database follows its own operational backup policy and is not modified
or restored by this application.

## Validation performed

- Fresh in-memory SQLite migrations are exercised by every test using Laravel's
  `RefreshDatabase` trait.
- Authentication, RBAC, tenant isolation, branch isolation, imports, analytics,
  and KPI tests pass.
- MySQL-specific MIS calculations are skipped by the SQLite test profile and
  must be run in a MySQL staging pipeline before production approval.

## Deployment blockers

- Verified production/staging database backups require DBA access.
- HIMS column mapping and accuracy reconciliation require read-only HIMS
  credentials and representative approved data.
- MySQL-specific test execution, performance/load testing, and backup-restore
  drills require a staging MySQL service.
- The remaining historical migrations should be consolidated into a formally
  versioned baseline only after an old-to-new data rehearsal is approved; doing
  that against an existing database without the mapping/backup gate would risk
  losing migration history or operational configuration.
