import { useEffect } from "react";
import { motion, AnimatePresence } from "framer-motion";
import { useSelector, useDispatch } from "react-redux";
import { useLocation, NavLink } from "react-router-dom";
import { ChevronRight, Home, Menu, Hospital } from "lucide-react";
import {
    selectSidebarOpen,
    setSidebarOpen,
    toggleSidebar,
    selectDarkMode,
} from "../../store/reportSlice";
import { Sidebar } from "./Sidebar";
import { useIsMobile } from "../../hooks/useIsMobile";
import { useUrlFilters } from "../../hooks/useUrlFilters";
import { ReportGlobalFilters } from "../ui/ReportGlobalFilters";

const DATE_FILTER_ROUTES = new Set([
    "/brm",
    "/financial",
    "/operational",
    "/surgery",
    "/pharmacy",
    "/doctors",
    "/departments",
    "/branch-comparison",
    "/patient-analytics",
    "/encounter-analytics",
    "/payment-analytics",
]);
const SHELL_FILTER_ROUTES = new Set(["/branch-comparison", "/payment-analytics"]);

function ReportFilterSync() {
    useUrlFilters();
    return null;
}

import { masters } from "../../pages/masters/catalog";

const BREADCRUMB_MAP = Object.fromEntries(
    Object.keys(masters).map((key) => [`/admin/${key}`, ["Administration", "Masters"]]),
);

const Breadcrumb = () => {
    const { pathname } = useLocation();
    const crumbs = BREADCRUMB_MAP[pathname] || [];
    if (!crumbs.length) return null;
    return (
        <nav
            aria-label="Breadcrumb"
            className="flex items-center gap-1.5 text-[11px]"
            style={{ color: "var(--color-muted)" }}
        >
            <NavLink
                to="/dashboard"
                aria-label="Dashboard"
                className="transition-colors no-underline"
                style={{ color: "var(--color-muted)" }}
            >
                <Home className="w-3.5 h-3.5" />
            </NavLink>
            {crumbs.map((c, i) => (
                <span key={i} className="flex items-center gap-1.5">
                    <ChevronRight className="w-3 h-3" aria-hidden="true" />
                    <span
                        className={i === crumbs.length - 1 ? "font-600" : ""}
                        style={{
                            color:
                                i === crumbs.length - 1
                                    ? "var(--color-text)"
                                    : "var(--color-muted)",
                        }}
                    >
                        {c}
                    </span>
                </span>
            ))}
        </nav>
    );
};

export const AppLayout = ({ children, topbar, onPrint }) => {
    const open = useSelector(selectSidebarOpen);
    const darkMode = useSelector(selectDarkMode);
    const dispatch = useDispatch();

    const isMobile = useIsMobile();
    const { pathname } = useLocation();
    const showBreadcrumb = Boolean(BREADCRUMB_MAP[pathname]);

    const showGlobalFilters = SHELL_FILTER_ROUTES.has(pathname);
    const syncFilters = DATE_FILTER_ROUTES.has(pathname) || pathname === "/dashboard";

    useEffect(() => {
        if (darkMode) document.documentElement.dataset.theme = "dark";
        else delete document.documentElement.dataset.theme;
    }, [darkMode]);

    return (
        <div
            className="flex h-dvh overflow-hidden"
            style={{
                background: "var(--color-background)",
                color: "var(--color-text)",
            }}
        >
            <AnimatePresence>
                {isMobile && open && (
                    <motion.div
                        key="backdrop"
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: 0.18 }}
                        className="sidebar-backdrop"
                        onClick={() => dispatch(setSidebarOpen(false))}
                    />
                )}
            </AnimatePresence>

            <Sidebar isMobile={isMobile} />

            <motion.div
                animate={{ marginLeft: isMobile ? 0 : open ? 240 : 64 }}
                transition={{ duration: 0.22, ease: "easeInOut" }}
                className="flex flex-1 min-w-0 flex-col overflow-hidden"
            >
                {isMobile && (
                    <div
                        className="flex items-center gap-3 px-3 h-12 flex-shrink-0"
                        style={{
                            background: "var(--color-surface)",
                            borderBottom: "1px solid var(--color-border)",
                        }}
                    >
                        <button
                            type="button"
                            onClick={() => dispatch(toggleSidebar())}
                            aria-label="Open navigation menu"
                            className="w-8 h-8 flex items-center justify-center rounded-md transition-colors border-0 cursor-pointer focus-ring"
                            style={{ color: "var(--color-text)" }}
                        >
                            <Menu className="w-4.5 h-4.5" />
                        </button>
                        <div className="flex items-center gap-2">
                            <div
                                className="w-6 h-6 rounded-md flex items-center justify-center"
                                style={{ background: "var(--color-primary)" }}
                            >
                                <Hospital className="w-3.5 h-3.5 text-white" />
                            </div>
                            <span
                                className="text-[13px] font-600"
                                style={{ color: "var(--color-text)" }}
                            >
                                Hospital MIS
                            </span>
                        </div>
                    </div>
                )}

                {showBreadcrumb && (
                    <div
                        className="px-5 py-2"
                        style={{
                            background: "var(--color-surface)",
                            borderBottom: "1px solid var(--color-border)",
                        }}
                    >
                        <Breadcrumb />
                    </div>
                )}

                {topbar}
                {syncFilters && <ReportFilterSync key={pathname} />}
                {showGlobalFilters && <ReportGlobalFilters />}

                <div className="enterprise-page flex-1 min-h-0 overflow-y-auto">
                    {children}
                </div>
            </motion.div>
        </div>
    );
};
