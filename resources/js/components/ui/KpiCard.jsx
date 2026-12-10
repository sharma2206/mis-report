import { ArrowDownRight, ArrowRight, ArrowUpRight, Minus } from 'lucide-react';
import { cn } from '../../utils/cn';

const trendConfig = {
    up: { Icon: ArrowUpRight, color: 'var(--color-success)' },
    down: { Icon: ArrowDownRight, color: 'var(--color-danger)' },
    flat: { Icon: Minus, color: 'var(--color-muted)' },
};

export const KpiCard = ({
    label,
    value,
    detail,
    comparison,
    trend = 'flat',
    target,
    icon: Icon,
    onClick,
    unavailable = false,
    className,
}) => {
    const TrendIcon = trendConfig[trend]?.Icon || Minus;
    const trendColor = trendConfig[trend]?.color || 'var(--color-muted)';
    const Tag = onClick && !unavailable ? 'button' : 'article';

    return (
        <Tag
            type={Tag === 'button' ? 'button' : undefined}
            onClick={Tag === 'button' ? onClick : undefined}
            className={cn(
                'workspace-panel relative h-full min-h-28 w-full p-3 text-left transition-colors sm:p-4',
                onClick && !unavailable && 'cursor-pointer hover:bg-[var(--color-hover-bg)]',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <p className="min-w-0 text-xs font-semibold leading-snug text-[var(--color-text-secondary)]">{label}</p>
                {Icon && <span className="workspace-icon"><Icon className="size-4" aria-hidden="true" /></span>}
            </div>
            {unavailable ? (
                <div className="mt-4">
                    <p className="text-[14px] font-600" style={{ color: 'var(--color-muted)' }}>Source not connected</p>
                    <p className="text-[11px] mt-1" style={{ color: 'var(--color-text-faint)' }}>Connect a verified HIMS source to enable this metric.</p>
                </div>
            ) : (
                <>
                    <p className="mt-2 text-[clamp(1.2rem,2vw,1.65rem)] font-semibold leading-tight tracking-tight tabular-nums text-[var(--color-text)]">{value ?? '—'}</p>
                    {detail && <p className="mt-1 text-xs text-[var(--color-muted)]">{detail}</p>}
                    {(comparison || target || onClick) && <div className="mt-2 flex flex-wrap items-center gap-2 text-xs">
                        {comparison && (
                            <span className="inline-flex items-center gap-1 font-600" style={{ color: trendColor }}>
                                <TrendIcon className="w-3.5 h-3.5" aria-hidden="true" />
                                {comparison}
                            </span>
                        )}
                        {target && <span style={{ color: 'var(--color-muted)' }}>Target {target}</span>}
                        {onClick && <ArrowRight className="w-3.5 h-3.5 ml-auto" style={{ color: 'var(--color-muted)' }} aria-hidden="true" />}
                    </div>}
                </>
            )}
        </Tag>
    );
};
