import React from "react";
import { cn } from "../../utils/cn";

export const FormField = ({
    label,
    htmlFor,
    required,
    helper,
    error,
    children,
    className = "",
}) => (
    <div className={cn("space-y-1.5", className)}>
        {label && (
            <label
                htmlFor={htmlFor}
                className="block text-[12px] font-600 text-[var(--color-text-secondary)]"
            >
                {label}
                {required && (
                    <span
                        className="ml-1 text-[var(--color-danger)]"
                        aria-hidden="true"
                    >
                        *
                    </span>
                )}
            </label>
        )}
        {children}
        {error ? (
            <p className="text-[12px] text-[var(--color-danger)]" role="alert">
                {error}
            </p>
        ) : helper ? (
            <p className="text-[12px] text-[var(--color-muted)]">{helper}</p>
        ) : null}
    </div>
);

export const TextInput = ({ className = "", invalid, ...props }) => (
    <input
        className={cn(
            "design-input",
            invalid && "design-input-error",
            className,
        )}
        aria-invalid={invalid ? "true" : undefined}
        {...props}
    />
);
export const TextArea = ({ className = "", invalid, ...props }) => (
    <textarea
        className={cn(
            "design-input design-textarea",
            invalid && "design-input-error",
            className,
        )}
        aria-invalid={invalid ? "true" : undefined}
        {...props}
    />
);
export const SelectField = ({
    className = "",
    invalid,
    children,
    ...props
}) => (
    <select
        className={cn(
            "design-input",
            invalid && "design-input-error",
            className,
        )}
        aria-invalid={invalid ? "true" : undefined}
        {...props}
    >
        {children}
    </select>
);
