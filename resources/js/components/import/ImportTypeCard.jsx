import React from "react";
import { cn } from "../../utils/cn";

export const ImportTypeCard = ({
    icon: Icon,
    title,
    description,
    status,
    onClick,
    accent = "blue",
}) => {
    const colors = {
        blue: "bg-blue-50 text-blue-700",
        green: "bg-emerald-50 text-emerald-700",
        violet: "bg-violet-50 text-violet-700",
        red: "bg-red-50 text-red-700",
        amber: "bg-amber-50 text-amber-700",
        cyan: "bg-cyan-50 text-cyan-700",
    };
    return (
        <button
            type="button"
            onClick={onClick}
            className="rounded-[var(--radius-panel)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4 text-left shadow-sm transition-colors hover:border-[var(--color-primary)]"
        >
            <div className="flex items-start gap-3">
                <span
                    className={cn(
                        "flex h-9 w-9 flex-none items-center justify-center rounded-lg",
                        colors[accent],
                    )}
                >
                    {Icon && <Icon className="h-4 w-4" />}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block text-[13px] font-700 text-[var(--color-text)]">
                        {title}
                    </span>
                    <span className="mt-1 block text-[11px] leading-relaxed text-[var(--color-text-secondary)]">
                        {description}
                    </span>
                </span>
            </div>
            {status && (
                <span className="mt-3 block text-[11px] font-600 text-[var(--color-muted)]">
                    {status}
                </span>
            )}
        </button>
    );
};
