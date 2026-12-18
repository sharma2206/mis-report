import { useEffect, useRef, useState } from "react";
import { motion, AnimatePresence, useReducedMotion } from "framer-motion";
import { useSelector } from "react-redux";
import { useLocation, NavLink } from "react-router-dom";
import { ChevronRight, Home, Menu, Hospital } from "lucide-react";
import {
    selectSidebarOpen,
    selectDarkMode,
} from "../../store/reportSlice";
import { Sidebar } from "./Sidebar";
import { useIsMobile } from "../../hooks/useIsMobile";
import { useUrlFilters } from "../../hooks/useUrlFilters";
import { ReportGlobalFilters } from "../ui/ReportGlobalFilters";
import { MASTER_DATA_NAV } from "../../routes/navigation";

const DATE_FILTER_ROUTES = new Set([
    "/brm",
    "/financial",
    "/operational",
    "/surgery",
    "/laboratory",
    "/radiology",
    "/pharmacy",
    "/doctors",
    "/departments",
    "/branch-comparison",
    "/patient-analytics",
    "/patient-registration",
    "/encounter-analytics",
    "/payment-analytics",
]);
const SHELL_FILTER_ROUTES = new Set(["/branch-comparison", "/payment-analytics"]);

function ReportFilterSync() {
    useUrlFilters();
    return null;
}

const BREADCRUMB_MAP = Object.fromEntries(
    MASTER_DATA_NAV.items.map(({ path, label }) => [path, [MASTER_DATA_NAV.label, label]]),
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

export const AppLayout = ({ children, topbar }) => {
    const open = useSelector(selectSidebarOpen);
    const darkMode = useSelector(selectDarkMode);
    const isMobile = useIsMobile();
    const [mobileOpen, setMobileOpen] = useState(false);
    const reducedMotion = useReducedMotion();
    const menuTrigger = useRef(null);
    const closeMenu = useRef(null);
    const pageContent = useRef(null);
    const mobileMenuOpen = isMobile && mobileOpen;
    const closeMobileMenu = () => setMobileOpen(false);
    const { pathname } = useLocation();
    const showBreadcrumb = Boolean(BREADCRUMB_MAP[pathname]);

    const showGlobalFilters = SHELL_FILTER_ROUTES.has(pathname);
    const syncFilters = DATE_FILTER_ROUTES.has(pathname) || pathname === "/dashboard";

    useEffect(() => {
        if (darkMode) document.documentElement.dataset.theme = "dark";
        else delete document.documentElement.dataset.theme;
    }, [darkMode]);

    useEffect(() => {
        if (!mobileMenuOpen) return;

        closeMenu.current?.focus();
        return () => menuTrigger.current?.focus();
    }, [mobileMenuOpen]);

    return (
        <div
            className="flex h-dvh overflow-hidden"
            onKeyDown={(event) => {
                if (mobileMenuOpen && event.key === "Escape") {
                    closeMobileMenu();
                }
            }}
            style={{
                background: "var(--color-background)",
                color: "var(--color-text)",
            }}
        >
            <AnimatePresence>
                {mobileMenuOpen && (
                    <motion.div
                        key="backdrop"
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: reducedMotion ? 0 : 0.18 }}
                        className="sidebar-backdrop"
                        aria-hidden="true"
                        onClick={closeMobileMenu}
                    />
                )}
            </AnimatePresence>

            <Sidebar isMobile={isMobile} mobileOpen={mobileMenuOpen} closeMobileMenu={closeMobileMenu} closeMenuRef={closeMenu} />

            <motion.div
                animate={{ marginLeft: isMobile ? 0 : open ? 240 : 64 }}
                transition={{ duration: reducedMotion ? 0 : 0.22, ease: "easeInOut" }}
                className="flex flex-1 min-w-0 flex-col overflow-hidden"
                inert={mobileMenuOpen}
            >
                <a
                    href="#page-content"
                    className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-3 focus:rounded-md focus:bg-white focus:p-3 focus:text-slate-900"
                    onClick={(event) => {
                        event.preventDefault();
                        pageContent.current?.focus();
                    }}
                >
                    Skip to content
                </a>
                {isMobile && (
                    <div
                        className="flex items-center gap-3 px-3 h-12 flex-shrink-0"
                        style={{
                            background: "var(--color-surface)",
                            borderBottom: "1px solid var(--color-border)",
                        }}
                    >
                        <button
                            ref={menuTrigger}
                            type="button"
                            onClick={() => setMobileOpen(true)}
                            aria-label="Open navigation menu"
                            aria-controls="app-navigation"
                            aria-expanded={mobileMenuOpen}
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

                <div id="page-content" ref={pageContent} tabIndex={-1} className="enterprise-page flex-1 min-h-0 overflow-y-auto">
                    {children}
                </div>
            </motion.div>
        </div>
    );
};
