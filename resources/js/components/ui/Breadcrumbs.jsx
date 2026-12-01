import React from "react";
import { ChevronRight, Home } from "lucide-react";
import { NavLink } from "react-router-dom";

export const Breadcrumbs = ({ items = [] }) => (
    <nav
        aria-label="Breadcrumb"
        className="flex items-center gap-1.5 text-[12px] text-[var(--color-muted)]"
    >
        <NavLink
            to="/dashboard"
            aria-label="Dashboard"
            className="hover:text-[var(--color-primary)]"
        >
            <Home className="h-3.5 w-3.5" />
        </NavLink>
        {items.map((item, index) => (
            <span
                key={`${item}-${index}`}
                className="flex items-center gap-1.5"
            >
                <ChevronRight className="h-3 w-3" aria-hidden="true" />
                {item.href ? (
                    <NavLink
                        to={item.href}
                        className="hover:text-[var(--color-primary)]"
                    >
                        {item.label}
                    </NavLink>
                ) : (
                    <span
                        className={
                            index === items.length - 1
                                ? "font-600 text-[var(--color-text)]"
                                : ""
                        }
                    >
                        {item.label}
                    </span>
                )}
            </span>
        ))}
    </nav>
);
