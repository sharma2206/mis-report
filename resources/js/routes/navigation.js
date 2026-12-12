import {
    Activity, Banknote, Bell, Building2, ClipboardList, Clock, CreditCard,
    DollarSign, Download, FileText, GitCompare, LayoutDashboard, Pill,
    Scissors, Settings, ShieldCheck, Stethoscope, TrendingUp, Users, UserSearch,
} from "lucide-react";
import { hasAnyPermission } from "../utils/authorization";

import { masters, access } from "../pages/masters/catalog";

export const NAV_GROUPS = [
    {
        label: "Management",
        items: [
            { path: "/dashboard", label: "Dashboard", Icon: LayoutDashboard, permission: "dashboard.view" },
            { path: "/business-review", label: "Business Review", Icon: TrendingUp, permission: "brm_report.view" },
            { path: "/branch-comparison", label: "Branch Comparison", Icon: GitCompare, permission: "dashboard.drill_down" },
        ],
    },
    {
        label: "Reports",
        items: [
            { path: "/financial", label: "Financial Reports", Icon: DollarSign, permission: "financial.view" },
            { path: "/operational", label: "Operations Center", Icon: Activity, permission: "operational.view" },
            { path: "/mis", label: "Daily MIS", Icon: FileText, permission: "mis_report.view" },
            { path: "/brm", label: "Doctor-wise BRM", Icon: Banknote, permission: "brm_report.view" },
            { path: "/reports", label: "Report Center", Icon: ClipboardList, permission: "report_center.view" },
        ],
    },
    {
        label: "Analytics",
        items: [
            { path: "/doctors", label: "Doctors", Icon: Stethoscope, permission: "doctors.view" },
            { path: "/departments", label: "Departments", Icon: Building2, permission: "departments.view" },
            { path: "/surgery", label: "Surgery", Icon: Scissors, permission: "surgery.view" },
            { path: "/pharmacy", label: "Pharmacy", Icon: Pill, permission: "pharmacy.view" },
            { path: "/patient-analytics", label: "Patient Analytics", Icon: UserSearch, permission: "dashboard.view" },
            { path: "/encounter-analytics", label: "OP / IP / ER Analytics", Icon: Activity, permission: "dashboard.view" },
            { path: "/payment-analytics", label: "Payment Analytics", Icon: CreditCard, permission: "dashboard.view|financial.view" },
        ],
    },
    {
        label: "Data and delivery",
        items: [
            { path: "/import", label: "Import Center", Icon: Download, permission: "import_center.view" },
            { path: "/scheduler", label: "Scheduler", Icon: Clock, permission: "scheduler.view" },
            { path: "/notifications", label: "Notifications", Icon: Bell, permission: "notifications.view" },
        ],
    },
    {
        label: "Administration",
        items: Object.entries(masters).map(([key, name]) => ({
            path: `/admin/${key}`, label: `${name} Master`, Icon: ClipboardList, permission: access(key, "view"),
        })),
    },
    {
        label: "System",
        items: [
            { path: "/users", label: "Users", Icon: Users, permission: "users.view" },
            { path: "/roles", label: "Roles", Icon: ShieldCheck, permission: "roles.view" },
            { path: "/audit-logs", label: "Audit Logs", Icon: ClipboardList, permission: "audit_logs.view" },
            { path: "/settings", label: "Settings", Icon: Settings, permission: "settings.view" },
        ],
    },
];

export const applicationPages = NAV_GROUPS.flatMap(({ items }) => items);

export function landingPath(user) {
    if (!user) return "/login";

    return applicationPages.find(({ permission }) =>
        hasAnyPermission(user, ...permission.split("|"))
    )?.path ?? "/access-denied";
}
