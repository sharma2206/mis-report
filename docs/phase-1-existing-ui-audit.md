# Phase 1 – Existing UI Audit

**Date:** 2026-12-01

## Architecture

- Laravel serves the application and protected APIs.
- React 19 is mounted as the frontend SPA through Vite.
- React Router handles application routes.
- Redux Toolkit manages authentication, branch, date and layout state.
- TanStack Query handles server data caching.
- Tailwind CSS 4 supplies utility classes and centralized CSS tokens.
- Radix Dialog provides accessible modal primitives.
- TanStack Table provides reusable table foundations.
- Lucide React supplies the icon system.
- ECharts and Recharts provide chart rendering.
- React Hook Form and Zod are available for form validation.

## Existing layout

- `AppLayout` owns the authenticated application shell.
- `Sidebar` provides permission-filtered navigation, mobile drawer behavior and collapsed desktop mode.
- `Topbar` provides branch/date/export behavior and stale/loading indicators.
- `PageHeader` provides title, description, breadcrumb and actions.
- Login remains a separate public page.

## Existing reusable components

- Button, Dialog, DataTable, Badge, Section, KpiCard, ChartCard, EmptyState, Skeleton, FilterToolbar and PageContainer.
- DashboardCharts, EChart and RankedList for analytics.
- Import-specific file, validation and history components.
- Masters and module-specific components remain outside the global design foundation.

## Phase 1 implementation

- Added centralized semantic palette, status colors and control/table sizing tokens.
- Added reusable Card, FormField, PageContent, SectionHeader, StatusBadge and ConfirmDialog components.
- Added AppSidebar, AppHeader and Breadcrumbs compatibility exports.
- Extended the button system and dialog responsive behavior.
- Added profile, notification and sidebar-toggle controls to the existing top header using existing authentication and route APIs.
- Preserved the existing sidebar route groups and permission filtering.
- Preserved existing APIs, database schema, branches, dates, authentication and RBAC behavior.

## Not changed in Phase 1

- No backend endpoints or route definitions.
- No KPI definitions or calculations.
- No database models or migrations.
- No business-module page redesign.
- No mock data or invented navigation items.
