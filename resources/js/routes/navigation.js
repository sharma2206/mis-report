import {
    Activity, Banknote, Bell, Building2, ClipboardList, Clock, CreditCard,
    DollarSign, Download, FileText, GitCompare, KeyRound, LayoutDashboard, ListTree,
    MapPin, Pill, Scissors, Settings, Shield, ShieldCheck, Stethoscope, TrendingUp,
    Users, UserSearch, FlaskConical, ScanLine, UserPlus,
} from "lucide-react";
import { hasAnyPermission } from "../utils/authorization";

import { access } from "../pages/masters/catalog";

export const MASTER_DATA_NAV = {
    label: "Master Data",
    items: [
        { key: "branches", label: "Branch Setup", Icon: MapPin },
        { key: "departments", label: "Department Setup", Icon: Building2 },
        { key: "sub-departments", label: "Subdepartment Setup", Icon: ListTree },
        { key: "roles", label: "Role Catalog", Icon: Shield },
        { key: "permissions", label: "Permission Catalog", Icon: KeyRound },
    ].map(({ key, label, Icon }) => ({
        path: `/admin/${key}`, label, Icon, permission: access(key, "view"),
    })),
};

export const NAV_GROUPS = [
    {
        label: "Overview",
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
            { path: "/brm", label: "BRM by Doctor", Icon: Banknote, permission: "brm_report.view" },
            { path: "/reports", label: "Report Center", Icon: ClipboardList, permission: "report_center.view" },
        ],
    },
    {
        label: "Analytics",
        items: [
            { path: "/doctors", label: "Doctor Analytics", Icon: Stethoscope, permission: "doctors.view" },
            { path: "/departments", label: "Department Analytics", Icon: Building2, permission: "departments.view" },
            { path: "/surgery", label: "Surgery", Icon: Scissors, permission: "surgery.view" },
            { path: "/laboratory", label: "Laboratory", Icon: FlaskConical, permission: "operational.view|departments.view" },
            { path: "/radiology", label: "Radiology", Icon: ScanLine, permission: "operational.view|departments.view" },
            { path: "/pharmacy", label: "Pharmacy", Icon: Pill, permission: "pharmacy.view" },
            { path: "/patient-analytics", label: "Patient Analytics", Icon: UserSearch, permission: "dashboard.view" },
            { path: "/patient-registration", label: "Patient Registration", Icon: UserPlus, permission: "dashboard.view|operational.view" },
            { path: "/encounter-analytics", label: "OP / IP / ER Analytics", Icon: Activity, permission: "dashboard.view" },
            { path: "/payment-analytics", label: "Payment Analytics", Icon: CreditCard, permission: "dashboard.view|financial.view" },
        ],
    },
    {
        label: "Imports & Scheduling",
        items: [
            { path: "/import", label: "Import Center", Icon: Download, permission: "import_center.view" },
            { path: "/scheduler", label: "Report Schedules", Icon: Clock, permission: "scheduler.view" },
            { path: "/notifications", label: "Notifications", Icon: Bell, permission: "notifications.view" },
        ],
    },
    MASTER_DATA_NAV,
    {
        label: "System",
        items: [
            { path: "/users", label: "Users", Icon: Users, permission: "users.view" },
            { path: "/roles", label: "Roles & Permissions", Icon: ShieldCheck, permission: "roles.view" },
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
