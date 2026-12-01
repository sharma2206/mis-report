# Design System Documentation

## Foundation

- Font: Inter, with system fallbacks
- Page background: `#f4f6f8`
- Surface: `#ffffff`
- Text: `#0f172a`
- Muted text: `#64748b`
- Border: `#e2e8f0`
- Primary: `#1d4ed8`
- Success: `#047857`
- Warning: `#b45309`
- Danger: `#b91c1c`
- Sidebar: `#0f172a`

## Typography

- Display: 24px
- Page title: 20px
- Section title: 15px
- Body: 13px
- Small: 12px
- Caption: 11px

## Spacing

A 4px base scale is used: 4, 8, 12, 16, 20, 24 and 32px.

## Radius and shadow

- Controls: 8px
- Cards and panels: 10px
- Dropdown shadow: 8px 24px -8px rgba(15,23,42,0.18)
- Panel shadow: restrained 1–3px elevation

## Layout

- Desktop sidebar: 240px open, 64px collapsed
- Mobile sidebar: drawer, closed by default
- Topbar: 52px
- Main content: independently scrollable
- Maximum content width: 1600px

## Reusable components

Existing components include `AppLayout`, `Sidebar`, `Topbar`, `PageHeader`, `PageContainer`, `FilterToolbar`, `DataTable`, `KpiCard`, `ChartCard`, `EChart`, `DashboardCharts`, `Dialog`, `EmptyState`, `Skeleton`, `Badge`, `Button`, `DateRangeFilter`, `GlobalFilterBar`, `DrilldownDrawer`, and import-specific components.

## Interaction conventions

- Preserve existing routes and APIs
- Use permission-filtered navigation
- Do not use 403 responses to invalidate authentication
- Show loading, empty and error states
- Use Indian currency/date formatting where financial data is displayed
- Keep tables horizontally scrollable on small screens
- Use full-width stacked filters and form actions on mobile
