# Full Website UI Audit

**Audit date:** 2026-12-01

## Route inventory

| Route                        | Page                | Module                | Shared shell           | Permission                       | Status                             |
| ---------------------------- | ------------------- | --------------------- | ---------------------- | -------------------------------- | ---------------------------------- |
| `/dashboard`                 | Dashboard           | Executive Dashboard   | AppLayout + Topbar     | dashboard.view                   | Audited; redesign baseline applied |
| `/import`                    | ImportCenter        | Import Center         | AppLayout              | import_center.view               | Audited                            |
| `/reports`                   | ReportCenter        | Report Center         | AppLayout              | report_center.view               | Audited                            |
| `/mis`                       | MISReport           | MIS Reports           | AppLayout + Topbar     | mis_report.view                  | Audited                            |
| `/brm`                       | BRMReport           | BRM Reports           | AppLayout + Topbar     | brm_report.view                  | Audited                            |
| `/business-review/:section?` | BusinessReview      | Business Review       | AppLayout              | brm_report.view                  | Audited                            |
| `/financial`                 | Financial           | Financial Analytics   | AppLayout + Topbar     | financial.view                   | Audited                            |
| `/operational`               | Operational         | Operational Analytics | AppLayout + Topbar     | operational.view                 | Audited                            |
| `/doctors`                   | Doctors             | Doctor Analytics      | AppLayout + Topbar     | doctors.view                     | Audited                            |
| `/departments`               | Departments         | Department Analytics  | AppLayout + Topbar     | departments.view                 | Audited                            |
| `/surgery`                   | Surgery             | Surgery Analytics     | AppLayout + Topbar     | surgery.view                     | Audited                            |
| `/pharmacy`                  | Pharmacy            | Pharmacy Analytics    | AppLayout + Topbar     | pharmacy.view                    | Audited                            |
| `/branch-comparison`         | BranchComparison    | Branch Comparison     | AppLayout + Topbar     | dashboard.drill_down             | Audited                            |
| `/patient-analytics`         | PatientAnalytics    | Patient Analytics     | AppLayout + Topbar     | dashboard.view                   | Audited                            |
| `/payment-analytics`         | PaymentAnalytics    | Payment Analytics     | AppLayout + Topbar     | dashboard.view or financial.view | Audited                            |
| `/notifications`             | Notifications       | Notifications         | AppLayout + Topbar     | notifications.view               | Audited                            |
| `/users`                     | Users               | User Management       | AppLayout + Topbar     | users.view                       | Audited                            |
| `/roles`                     | Roles               | Role Management       | AppLayout + Topbar     | roles.view                       | Audited                            |
| `/scheduler`                 | Scheduler           | Scheduler             | AppLayout + Topbar     | scheduler.view                   | Audited                            |
| `/audit-logs`                | AuditLogs           | Audit Logs            | AppLayout + Topbar     | audit_logs.view                  | Audited                            |
| `/settings`                  | Settings            | Settings              | AppLayout + Topbar     | settings.view                    | Audited                            |
| `/admin/branches`            | BranchMaster        | Branch Master         | AppLayout + PageHeader | branches.view                    | Audited                            |
| `/admin/departments`         | DepartmentMaster    | Department Master     | AppLayout + PageHeader | departments.view                 | Audited                            |
| `/admin/sub-departments`     | SubDepartmentMaster | Sub Department Master | AppLayout + PageHeader | sub-departments.view             | Audited                            |
| `/admin/roles`               | RoleMaster          | Role Master           | AppLayout + PageHeader | roles.view                       | Audited                            |
| `/admin/permissions`         | PermissionMaster    | Permission Master     | AppLayout + PageHeader | permissions.view                 | Audited                            |
| `/login`                     | Login               | Authentication        | Standalone             | Public                           | Audited                            |
| `/upload`                    | Redirect            | Legacy upload URL     | Redirect to `/import`  | import_center.view               | Audited; preserved redirect        |

## Navigation structure

The existing sidebar is permission-filtered and contains Dashboard, Import Center, Report Center, MIS/BRM/Business Review, financial and operational reports, branch comparison, clinical and patient analytics, notifications, masters, scheduler, users, roles, audit logs and settings.

## Existing UI foundations

- React 19 + React Router + Redux Toolkit
- TanStack Query
- Tailwind CSS 4
- Lucide icons
- ECharts and Recharts
- Radix Dialog
- Shared AppLayout, Sidebar, Topbar, PageHeader, DataTable, charts and status components

## Constraints preserved

No backend routes, database structures, KPI calculations, tenant checks or RBAC rules were changed during the UI audit.
