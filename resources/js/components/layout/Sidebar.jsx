import { useMemo, useState } from "react";
import { NavLink, useLocation } from "react-router-dom";
import { motion, AnimatePresence, useReducedMotion } from "framer-motion";
import { ChevronLeft, Hospital, LogOut, Moon, Search, Sun, X } from "lucide-react";
import { useDispatch, useSelector } from "react-redux";
import {
    selectSidebarOpen,
    toggleSidebar,
    selectDarkMode,
    toggleDarkMode,
} from "../../store/reportSlice";
import { selectUser } from "../../store/authSlice";
import { useAuth } from "../../hooks/useAuth";
import { usePermissions } from "../../hooks/usePermissions";
import { cn } from "../../utils/cn";

import { NAV_GROUPS } from "../../routes/navigation";

export const Sidebar = ({ isMobile, mobileOpen, closeMobileMenu, closeMenuRef }) => {
    const desktopOpen = useSelector(selectSidebarOpen);
    const open = isMobile ? mobileOpen : desktopOpen;
    const darkMode = useSelector(selectDarkMode);
    const user = useSelector(selectUser);
    const dispatch = useDispatch();
    const { logout } = useAuth();
    const { canAny } = usePermissions();
    const reducedMotion = useReducedMotion();

    const { pathname } = useLocation();
    const [mastersOpen, setMastersOpen] = useState(null);
    const showMasters = mastersOpen ?? pathname.startsWith("/admin/");
    const [navQuery, setNavQuery] = useState("");
    const name = user?.name || user?.email || "User";
    const role = user?.roles?.[0]?.name || user?.role || "viewer";
    const initial = name.charAt(0).toUpperCase();
    const query = navQuery.trim().toLowerCase();

    const groups = useMemo(
        () =>
            NAV_GROUPS.map(({ label, items }) => ({
                label,
                items: items.filter((item) => {
                    if (
                        item.permission &&
                        !canAny(...item.permission.split("|"))
                    )
                        return false;
                    if (query && !item.label.toLowerCase().includes(query))
                        return false;
                    return true;
                }),
            })).filter((group) => group.items.length > 0),
        [canAny, query],
    );

    const handleNavClick = () => {
        if (isMobile) closeMobileMenu();
    };

    const sidebarAnimate = isMobile
        ? { x: open ? 0 : -280, width: 240 }
        : { width: open ? 240 : 64, x: 0 };

    return (
        <motion.aside
            id="app-navigation"
            role={isMobile ? "dialog" : undefined}
            aria-label="Application navigation"
            aria-modal={isMobile && open ? true : undefined}
            inert={isMobile && !open}
            animate={sidebarAnimate}
            transition={{ duration: reducedMotion ? 0 : 0.22, ease: "easeInOut" }}
            className="fixed left-0 top-0 bottom-0 z-50 flex flex-col overflow-hidden"
            style={{
                background: "var(--color-sidebar)",
                borderRight: "1px solid rgba(255,255,255,0.06)",
            }}
        >
            {/* ── Brand row ── */}
            <div
                className="flex items-center gap-2.5 px-3 py-3.5 flex-shrink-0"
                style={{ borderBottom: "1px solid rgba(255,255,255,0.06)" }}
            >
                <div
                    className="w-8 h-8 rounded-md flex items-center justify-center flex-shrink-0"
                    style={{ background: "var(--color-primary)" }}
                >
                    <Hospital className="w-4 h-4 text-white" />
                </div>
                <AnimatePresence>
                    {(open || isMobile) && (
                        <motion.div
                            initial={{ opacity: 0 }}
                            animate={{ opacity: 1 }}
                            exit={{ opacity: 0 }}
                            transition={{ duration: 0.15 }}
                            className="flex items-center gap-2 overflow-hidden flex-1 min-w-0"
                        >
                            <span className="min-w-0">
                                <span className="block text-[13px] font-600 text-white whitespace-nowrap truncate">
                                    Hospital MIS
                                </span>
                                <span
                                    className="block text-[10px] whitespace-nowrap truncate"
                                    style={{
                                        color: "var(--color-sidebar-muted)",
                                    }}
                                >
                                    Operations
                                </span>
                            </span>
                        </motion.div>
                    )}
                </AnimatePresence>

                {isMobile ? (
                    <button
                        ref={closeMenuRef}
                        type="button"
                        aria-label="Close navigation"
                        onClick={closeMobileMenu}
                        className="w-7 h-7 rounded-lg flex items-center justify-center cursor-pointer border-0 transition-colors flex-shrink-0 ml-auto"
                        style={{
                            background: "rgba(255,255,255,0.07)",
                            color: "rgba(255,255,255,0.5)",
                        }}
                    >
                        <X className="w-4 h-4" />
                    </button>
                ) : (
                    <button
                        type="button"
                        aria-label={
                            open ? "Collapse sidebar" : "Expand sidebar"
                        }
                        onClick={() => dispatch(toggleSidebar())}
                        className={cn(
                            "w-6 h-6 rounded-md cursor-pointer border-0 flex items-center justify-center transition-colors flex-shrink-0",
                            open ? "ml-auto" : "mx-auto",
                        )}
                        style={{
                            background: "rgba(255,255,255,0.07)",
                            color: "rgba(255,255,255,0.45)",
                        }}
                    >
                        <motion.div
                            animate={{ rotate: open ? 0 : 180 }}
                            transition={{ duration: 0.22 }}
                        >
                            <ChevronLeft className="w-3.5 h-3.5" />
                        </motion.div>
                    </button>
                )}
            </div>

            {(open || isMobile) && (
                <div className="px-3 py-2 flex-shrink-0">
                    <label
                        className="flex items-center gap-2 px-2.5 h-8 rounded-md"
                        style={{ background: "rgba(255,255,255,0.06)" }}
                    >
                        <Search
                            className="w-3.5 h-3.5 flex-shrink-0"
                            style={{ color: "var(--color-sidebar-muted)" }}
                        />
                        <input
                            type="search"
                            value={navQuery}
                            onChange={(e) => setNavQuery(e.target.value)}
                            placeholder="Search modules"
                            aria-label="Search modules"
                            className="w-full bg-transparent border-0 outline-none text-[12px] text-white placeholder:text-white/35"
                        />
                    </label>
                </div>
            )}

            {/* ── Nav ── */}
            <nav
                aria-label="Primary"
                className="sidebar-scroll flex-1 py-2 overflow-y-auto overflow-x-hidden"
                style={{
                    scrollbarWidth: "thin",
                    scrollbarColor: "rgba(255,255,255,0.12) transparent",
                }}
            >
                <div className="px-2">
                    {groups.length === 0 && (
                        <p
                            className="px-3 py-4 text-[12px]"
                            style={{ color: "var(--color-sidebar-muted)" }}
                        >
                            No matching modules
                        </p>
                    )}
                    {groups.map(({ label, items: visibleItems }) => {
                        return (
                            <div key={label}>
                                <AnimatePresence>
                                    {(open || isMobile) && (
                                        <motion.div
                                            initial={{ opacity: 0 }}
                                            animate={{ opacity: 1 }}
                                            exit={{ opacity: 0 }}
                                            transition={{ duration: 0.12 }}
                                            className="text-[9px] font-700 uppercase tracking-widest px-2 pt-3 pb-1 whitespace-nowrap"
                                            style={{
                                                color: "var(--color-sidebar-muted)",
                                            }}
                                        >
                                            {label}
                                        </motion.div>
                                    )}
                                </AnimatePresence>
                                {!open && !isMobile && (
                                    <div
                                        className="my-2 h-px mx-1"
                                        style={{
                                            background:
                                                "rgba(255,255,255,0.06)",
                                        }}
                                    />
                                )}

                                {label === "Administration" && (open || isMobile) && <button type="button" aria-expanded={showMasters} onClick={() => setMastersOpen(!showMasters)} className="px-3 py-2 text-xs text-white">Masters {showMasters ? "▾" : "▸"}</button>}
                                {(label !== "Administration" || showMasters || query || !open) && visibleItems.map(
                                    ({
                                        path,
                                        label: itemLabel,
                                        Icon,
                                    }) => (
                                        <div key={path} className={label === "Administration" && open ? "ml-3 border-l border-white/10" : ""}>
                                            <NavLink
                                                title={itemLabel}
                                                aria-label={itemLabel}
                                                to={path}
                                                onClick={handleNavClick}
                                                className={({ isActive }) =>
                                                    cn(
                                                        "flex items-center gap-3 px-3 py-2 rounded-md cursor-pointer border-0 text-left w-full transition-colors duration-150 mb-0.5 font-500 text-[13px] whitespace-nowrap no-underline relative",
                                                        isActive
                                                            ? "text-white"
                                                            : "hover:text-white/85",
                                                    )
                                                }
                                                style={({ isActive }) =>
                                                    isActive
                                                        ? {
                                                              background:
                                                                  "var(--color-sidebar-active)",
                                                              color: "#fff",
                                                          }
                                                        : {
                                                              color: "rgba(255,255,255,0.62)",
                                                          }
                                                }
                                            >
                                                {({ isActive }) => (
                                                    <>
                                                        {isActive && (
                                                            <span
                                                                className="absolute left-0 top-1.5 bottom-1.5 w-0.5 rounded-r-full"
                                                                style={{
                                                                    background:
                                                                        "var(--color-primary)",
                                                                }}
                                                            />
                                                        )}
                                                        <Icon
                                                            className="w-4 h-4 flex-shrink-0"
                                                            style={{
                                                                color: isActive
                                                                    ? "#fff"
                                                                    : "rgba(255,255,255,0.55)",
                                                            }}
                                                        />
                                                        <AnimatePresence>
                                                            {(open ||
                                                                isMobile) && (
                                                                <motion.span
                                                                    initial={{
                                                                        opacity: 0,
                                                                        width: 0,
                                                                    }}
                                                                    animate={{
                                                                        opacity: 1,
                                                                        width: "auto",
                                                                    }}
                                                                    exit={{
                                                                        opacity: 0,
                                                                        width: 0,
                                                                    }}
                                                                    transition={{
                                                                        duration: 0.15,
                                                                    }}
                                                                    className="overflow-hidden flex-1 min-w-0"
                                                                >
                                                                    {itemLabel}
                                                                </motion.span>
                                                            )}
                                                        </AnimatePresence>
                                                    </>
                                                )}
                                            </NavLink>
                                        </div>
                                    ),
                                )}
                            </div>
                        );
                    })}

                    <div
                        className="my-2 h-px mx-1"
                        style={{ background: "rgba(255,255,255,0.06)" }}
                    />

                    {/* Dark mode toggle */}
                    <button
                        type="button"
                        aria-pressed={darkMode}
                        onClick={() => dispatch(toggleDarkMode())}
                        className="flex items-center gap-3 px-3 py-2 rounded-md transition-colors duration-150 font-500 text-[13px] whitespace-nowrap w-full border-0 text-left cursor-pointer mb-0.5"
                        style={{ color: "rgba(255,255,255,0.5)" }}
                        onMouseEnter={(e) => {
                            e.currentTarget.style.background =
                                "rgba(255,255,255,0.07)";
                            e.currentTarget.style.color =
                                "rgba(255,255,255,0.85)";
                        }}
                        onMouseLeave={(e) => {
                            e.currentTarget.style.background = "transparent";
                            e.currentTarget.style.color =
                                "rgba(255,255,255,0.5)";
                        }}
                    >
                        {darkMode ? (
                            <Sun className="w-4 h-4 flex-shrink-0" />
                        ) : (
                            <Moon className="w-4 h-4 flex-shrink-0" />
                        )}
                        <AnimatePresence>
                            {(open || isMobile) && (
                                <motion.span
                                    initial={{ opacity: 0, width: 0 }}
                                    animate={{ opacity: 1, width: "auto" }}
                                    exit={{ opacity: 0, width: 0 }}
                                    transition={{ duration: 0.15 }}
                                    className="overflow-hidden"
                                >
                                    {darkMode ? "Light Mode" : "Dark Mode"}
                                </motion.span>
                            )}
                        </AnimatePresence>
                    </button>

                    <button
                        type="button"
                        onClick={logout}
                        className="flex items-center gap-3 px-3 py-2 rounded-md transition-colors duration-150 font-500 text-[13px] whitespace-nowrap w-full border-0 text-left cursor-pointer"
                        style={{ color: "rgba(252,165,165,0.6)" }}
                        onMouseEnter={(e) => {
                            e.currentTarget.style.background =
                                "rgba(239,68,68,0.1)";
                            e.currentTarget.style.color = "#fca5a5";
                        }}
                        onMouseLeave={(e) => {
                            e.currentTarget.style.background = "transparent";
                            e.currentTarget.style.color =
                                "rgba(252,165,165,0.6)";
                        }}
                    >
                        <LogOut className="w-4 h-4 flex-shrink-0" />
                        <AnimatePresence>
                            {(open || isMobile) && (
                                <motion.span
                                    initial={{ opacity: 0, width: 0 }}
                                    animate={{ opacity: 1, width: "auto" }}
                                    exit={{ opacity: 0, width: 0 }}
                                    transition={{ duration: 0.15 }}
                                    className="overflow-hidden"
                                >
                                    Sign Out
                                </motion.span>
                            )}
                        </AnimatePresence>
                    </button>
                </div>
            </nav>

            {/* ── User profile ── */}
            <div
                className="px-3 py-2.5 flex-shrink-0"
                style={{ borderTop: "1px solid rgba(255,255,255,0.06)" }}
            >
                <div className="flex items-center gap-2.5">
                    <div
                        className="w-7 h-7 rounded-full flex items-center justify-center text-white text-[11px] font-600 flex-shrink-0"
                        style={{ background: "var(--color-primary)" }}
                    >
                        {initial}
                    </div>
                    <AnimatePresence>
                        {(open || isMobile) && (
                            <motion.div
                                initial={{ opacity: 0 }}
                                animate={{ opacity: 1 }}
                                exit={{ opacity: 0 }}
                                transition={{ duration: 0.15 }}
                                className="overflow-hidden min-w-0"
                            >
                                <div
                                    className="text-[12px] font-600 truncate"
                                    style={{ color: "rgba(255,255,255,0.8)" }}
                                >
                                    {name}
                                </div>
                                <div
                                    className="text-[10px] capitalize"
                                    style={{ color: "rgba(255,255,255,0.3)" }}
                                >
                                    {role}
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </div>
            </div>
        </motion.aside>
    );
};
