import { cn } from '../../utils/cn';

/**
 * Shared section card used across all report and analytics pages.
 * Consistent header with icon + title, optional action slot, padded body.
 */
export const Section = ({ id, title, icon: Icon, children, action, className, compact = false }) => (
    <section id={id} className={cn('workspace-panel overflow-hidden', className)}>
        <header className="workspace-panel-header">
            {Icon && (
                <div className="workspace-icon">
                    <Icon className="size-4" aria-hidden="true" />
                </div>
            )}
            <h2 className="workspace-panel-title min-w-0 flex-1">{title}</h2>
            {action && <div className="flex-shrink-0">{action}</div>}
        </header>
        <div className={compact ? 'p-3' : 'p-4'}>{children}</div>
    </section>
);
