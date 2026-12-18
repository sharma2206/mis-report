import axios from "axios";
import { useDispatch, useSelector } from "react-redux";
import { Link } from "react-router-dom";
import { useQuery } from "@tanstack/react-query";
import {
    Activity, ArrowUpRight, Building2, Clock, FileText,
    Moon, RefreshCw, Shield, Sun, UserRound, Users,
} from "lucide-react";
import { AppLayout } from "../components/layout/AppLayout";
import { Button } from "../components/ui/Button";
import { DateRangeFilter } from "../components/ui/DateRangeFilter";
import { PageHeader } from "../components/ui/PageHeader";
import { usePermissions } from "../hooks/usePermissions";
import { selectUser } from "../store/authSlice";
import { selectDarkMode, setDarkMode } from "../store/reportSlice";
import { access } from "./masters/catalog";

const administration = [
    { label: "Hospital Master", description: "Manage hospitals and regional settings", path: "/admin/hospitals", permission: access("hospitals", "view"), icon: Building2 },
    { label: "Branch Master", description: "Manage locations and bed capacity", path: "/admin/branches", permission: access("branches", "view"), icon: Building2 },
    { label: "Users", description: "Manage user accounts", path: "/users", permission: "users.view", icon: Users },
    { label: "Roles", description: "Review roles and permissions", path: "/roles", permission: "roles.view", icon: Shield },
    { label: "Scheduler", description: "Review report schedules and recent activity", path: "/scheduler", permission: "scheduler.view", icon: Clock },
    { label: "Audit Logs", description: "Review recorded account and report activity", path: "/audit-logs", permission: "audit_logs.view", icon: FileText },
];

function SettingsPanel({ title, icon: Icon, children, action }) {
    return (
        <section className="rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)]">
            <header className="flex flex-wrap items-center gap-3 border-b border-[var(--color-border)] px-5 py-4">
                <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-[var(--color-surface-secondary)] text-[var(--color-primary)]">
                    <Icon className="size-4" aria-hidden="true" />
                </span>
                <h2 className="grow text-sm font-semibold">{title}</h2>
                {action}
            </header>
            {children}
        </section>
    );
}

function Detail({ label, children }) {
    return (
        <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-3">
            <dt className="text-sm text-[var(--color-text-secondary)]">{label}</dt>
            <dd className="min-w-0 break-words text-sm font-medium">{children || "—"}</dd>
        </div>
    );
}

function ServiceStatus({ value, success, failure }) {
    if (value !== "ok" && value !== "error") return "Unknown";
    const healthy = value === "ok";

    return (
        <span className={`inline-flex items-center gap-2 rounded-full px-2.5 py-1 text-xs ${healthy ? "bg-emerald-100 text-emerald-800" : "bg-red-100 text-red-800"}`}>
            <span className="size-1.5 rounded-full bg-current" aria-hidden="true" />
            {healthy ? success : failure}
        </span>
    );
}

export default function Settings() {
    const dispatch = useDispatch();
    const user = useSelector(selectUser);
    const darkMode = useSelector(selectDarkMode);
    const { can } = usePermissions();
    const tools = administration.filter(({ permission }) => can(permission));
    const health = useQuery({
        queryKey: ["health-check"],
        queryFn: async ({ signal }) => (await axios.get("/api/health", {
            signal,
            timeout: 10000,
            validateStatus: (status) => status === 200 || status === 503,
        })).data,
        retry: false,
    });

    const roles = (user?.roles ?? []).filter((role) => role.is_active !== false).map((role) => role.name ?? role.slug).filter(Boolean);
    const checkedAt = health.data?.timestamp ? new Date(health.data.timestamp) : null;

    return (
        <AppLayout topbar={<PageHeader title="System Settings" description="Manage your preferences and check system availability." />}>
            <main className="mx-auto grid w-full max-w-6xl items-start gap-5 p-4 sm:p-6 lg:grid-cols-2">
                <div className="grid gap-5">
                    <SettingsPanel title="Preferences" icon={Sun}>
                        <div className="divide-y divide-[var(--color-border)] px-5">
                            <div className="flex flex-wrap items-center justify-between gap-3 py-4">
                                <div>
                                    <p className="text-sm font-medium">Appearance</p>
                                    <p className="mt-0.5 text-xs text-[var(--color-text-secondary)]">Saved in this browser</p>
                                </div>
                                <div role="group" aria-label="Appearance" className="flex gap-1 rounded-lg bg-[var(--color-surface-secondary)] p-1">
                                    {[{ label: "Light", dark: false, icon: Sun }, { label: "Dark", dark: true, icon: Moon }].map(({ label, dark, icon: Icon }) => (
                                        <button key={label} type="button" aria-pressed={darkMode === dark}
                                            onClick={() => dispatch(setDarkMode(dark))}
                                            className="focus-ring inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm text-[var(--color-text-secondary)] aria-pressed:bg-[var(--color-surface)] aria-pressed:font-semibold aria-pressed:text-[var(--color-primary)] aria-pressed:shadow-sm">
                                            <Icon className="size-4" aria-hidden="true" />
                                            {label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3 py-4">
                                <div>
                                    <p className="text-sm font-medium">Report period</p>
                                    <p className="mt-0.5 text-xs text-[var(--color-text-secondary)]">Applies to pages that use the global date filter</p>
                                </div>
                                <DateRangeFilter className="ml-auto" align="end" />
                            </div>
                        </div>
                    </SettingsPanel>

                    <SettingsPanel title="Signed-in account" icon={UserRound}>
                        <dl className="divide-y divide-[var(--color-border)] px-5 py-1">
                            <Detail label="Name">{user?.name}</Detail>
                            <Detail label="Email">{user?.email}</Detail>
                            <Detail label="Roles">{roles.join(", ") || user?.role}</Detail>
                            {user?.profile?.designation && <Detail label="Designation">{user.profile.designation}</Detail>}
                            {user?.default_branch && <Detail label="Default branch">{user.default_branch}</Detail>}
                        </dl>
                    </SettingsPanel>
                </div>

                <div className="grid gap-5">
                    <SettingsPanel title="System health" icon={Activity} action={
                        <Button type="button" size="sm" icon={RefreshCw} disabled={health.isFetching} onClick={() => health.refetch()}>
                            Refresh
                        </Button>
                    }>
                        <div className="px-5 py-1" aria-busy={health.isFetching}>
                            {health.isFetching && <p role="status" className="py-3 text-sm text-[var(--color-text-secondary)]">Checking system health…</p>}
                            {!health.isFetching && health.isError && (
                                <p role="alert" className="py-3 text-sm text-[var(--color-danger)]">Could not verify system health. Use Refresh to try again.</p>
                            )}
                            {!health.isFetching && !health.isError && (
                                <dl className="divide-y divide-[var(--color-border)]">
                                    <Detail label="API"><ServiceStatus value={health.data?.status} success="Operational" failure="Degraded" /></Detail>
                                    <Detail label="Database"><ServiceStatus value={health.data?.db} success="Connected" failure="Unavailable" /></Detail>
                                    <Detail label="Last checked">
                                        {checkedAt && !Number.isNaN(checkedAt.getTime()) && <time dateTime={health.data.timestamp}>
                                            {checkedAt.toLocaleString("en-IN", { dateStyle: "medium", timeStyle: "short" })}
                                        </time>}
                                    </Detail>
                                </dl>
                            )}
                        </div>
                    </SettingsPanel>

                    {tools.length > 0 && (
                        <SettingsPanel title="Administration" icon={Shield}>
                            <ul className="divide-y divide-[var(--color-border)] px-3 py-1">
                                {tools.map(({ label, description, path, icon: Icon }) => (
                                    <li key={path}>
                                        <Link to={path} className="focus-ring flex items-center gap-3 rounded-lg px-2 py-3 hover:bg-[var(--color-surface-secondary)]">
                                            <Icon className="size-4 shrink-0 text-[var(--color-text-secondary)]" aria-hidden="true" />
                                            <span className="grow">
                                                <span className="block text-sm font-medium">{label}</span>
                                                <span className="block text-xs text-[var(--color-text-secondary)]">{description}</span>
                                            </span>
                                            <ArrowUpRight className="size-4 shrink-0 text-[var(--color-text-secondary)]" aria-hidden="true" />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </SettingsPanel>
                    )}
                </div>
            </main>
        </AppLayout>
    );
}
