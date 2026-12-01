import { motion } from "framer-motion";
import { cn } from "../../utils/cn";

const variants = {
    primary:
        "bg-[var(--color-primary)] text-white border-transparent hover:bg-[var(--color-primary-hover)]",
    secondary:
        "bg-[var(--color-surface)] text-[var(--color-text-secondary)] border-[var(--color-border)] hover:border-[var(--color-primary)] hover:text-[var(--color-primary)] hover:bg-[var(--color-primary-light)]",
    outline:
        "bg-transparent text-[var(--color-primary)] border-[var(--color-border-strong)] hover:border-[var(--color-primary)] hover:bg-[var(--color-primary-light)]",
    ghost: "bg-transparent text-[var(--color-text-secondary)] border-transparent hover:bg-[var(--color-surface-secondary)]",
    destructive:
        "bg-[var(--color-danger)] text-white border-transparent hover:brightness-95",
    danger: "bg-white text-[var(--color-danger)] border-red-200 hover:border-red-400 hover:bg-red-50",
    success:
        "bg-white text-[var(--color-success)] border-emerald-200 hover:border-emerald-400 hover:bg-emerald-50",
    link: "bg-transparent text-[var(--color-primary)] border-transparent hover:underline p-0",
};

const sizes = {
    sm: "h-[32px] px-3 text-xs gap-1",
    md: "h-[40px] px-4 text-sm gap-1.5",
    lg: "h-[44px] px-5 text-sm gap-2",
    xl: "h-[48px] px-6 text-base gap-2",
    icon: "h-[40px] w-[40px] p-0",
};

export const Button = ({
    children,
    variant = "secondary",
    size = "md",
    className,
    disabled,
    loading,
    icon: Icon,
    iconEnd: IconEnd,
    as: Tag = "button",
    ...props
}) => (
    <motion.div
        whileTap={disabled ? {} : { scale: 0.97 }}
        className="inline-flex"
    >
        <Tag
            className={cn(
                "inline-flex items-center justify-center font-semibold border-[1.5px] rounded-lg transition-all duration-150 cursor-pointer select-none whitespace-nowrap",
                variants[variant],
                sizes[size],
                disabled && "opacity-50 cursor-not-allowed pointer-events-none",
                className,
            )}
            disabled={disabled || loading}
            {...props}
        >
            {loading ? (
                <span className="w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin" />
            ) : Icon ? (
                <Icon className="w-4 h-4 flex-shrink-0" />
            ) : null}
            {children}
            {IconEnd && !loading && (
                <IconEnd className="w-4 h-4 flex-shrink-0" />
            )}
        </Tag>
    </motion.div>
);
