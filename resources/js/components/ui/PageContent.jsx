import React from "react";
import { cn } from "../../utils/cn";

export const PageContent = ({ children, className = "" }) => (
    <div
        className={cn(
            "mx-auto w-full max-w-[1600px] space-y-4 px-4 py-4 sm:px-5 sm:py-5",
            className,
        )}
    >
        {children}
    </div>
);
export const SectionHeader = ({
    title,
    description,
    action,
    className = "",
}) => (
    <div
        className={cn(
            "flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between",
            className,
        )}
    >
        <div>
            <h2 className="text-[var(--text-section)] font-700 tracking-tight text-[var(--color-text)]">
                {title}
            </h2>
            {description && (
                <p className="mt-1 text-[13px] text-[var(--color-text-secondary)]">
                    {description}
                </p>
            )}
        </div>
        {action && (
            <div className="flex flex-wrap gap-2 sm:justify-end">{action}</div>
        )}
    </div>
);
