import React from "react";
import { cn } from "../../utils/cn";

export const Card = ({ children, className = "" }) => (
    <section
        className={cn(
            "rounded-[var(--radius-panel)] border border-[var(--color-border)] bg-[var(--color-surface)]",
            className,
        )}
        style={{ boxShadow: "var(--shadow-panel)" }}
    >
        {children}
    </section>
);
export const CardHeader = ({ children, className = "" }) => (
    <div
        className={cn(
            "flex items-center gap-3 border-b border-[var(--color-border)] px-4 py-3",
            className,
        )}
    >
        {children}
    </div>
);
export const CardTitle = ({ children, className = "" }) => (
    <h2
        className={cn(
            "text-[var(--text-card-title)] font-700 text-[var(--color-text)]",
            className,
        )}
    >
        {children}
    </h2>
);
export const CardDescription = ({ children, className = "" }) => (
    <p
        className={cn(
            "mt-1 text-[12px] text-[var(--color-text-secondary)]",
            className,
        )}
    >
        {children}
    </p>
);
export const CardContent = ({ children, className = "" }) => (
    <div className={cn("p-4", className)}>{children}</div>
);
export const CardFooter = ({ children, className = "" }) => (
    <div
        className={cn(
            "flex items-center justify-end gap-2 border-t border-[var(--color-border)] px-4 py-3",
            className,
        )}
    >
        {children}
    </div>
);
