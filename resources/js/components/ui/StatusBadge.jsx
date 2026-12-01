import React from "react";
import { cn } from "../../utils/cn";

const styles = {
    success: "border-emerald-200 bg-emerald-50 text-emerald-700",
    warning: "border-amber-200 bg-amber-50 text-amber-700",
    danger: "border-red-200 bg-red-50 text-red-700",
    info: "border-sky-200 bg-sky-50 text-sky-700",
    neutral: "border-slate-200 bg-slate-100 text-slate-600",
};
export const StatusBadge = ({
    children,
    status = "neutral",
    dot = true,
    className = "",
}) => (
    <span
        className={cn(
            "inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-600",
            styles[status] || styles.neutral,
            className,
        )}
    >
        {dot && (
            <span
                className="h-1.5 w-1.5 rounded-full bg-current"
                aria-hidden="true"
            />
        )}
        {children}
    </span>
);
