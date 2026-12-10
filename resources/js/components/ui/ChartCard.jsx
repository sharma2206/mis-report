export const ChartCard = ({ title, description, icon: Icon, actions, children, className = '' }) => (
    <section className={`workspace-panel overflow-hidden ${className}`}>
        <header className="workspace-panel-header">
            {Icon && (
                <span className="workspace-icon">
                    <Icon className="w-4 h-4" aria-hidden="true" />
                </span>
            )}
            <div className="min-w-0">
                <h2 className="workspace-panel-title">{title}</h2>
                {description && <p className="text-[11px] mt-0.5" style={{ color: 'var(--color-muted)' }}>{description}</p>}
            </div>
            {actions && <div className="ml-auto flex items-center gap-2">{actions}</div>}
        </header>
        <div className="p-4">{children}</div>
    </section>
);
