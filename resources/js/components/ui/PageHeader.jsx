import { ChevronRight, Home } from 'lucide-react';
import { NavLink } from 'react-router-dom';

export const PageHeader = ({ title, description, eyebrow, breadcrumbs = [], actions, icon: Icon }) => (
    <header className="page-heading">
        {breadcrumbs.length > 0 && (
            <nav aria-label="Breadcrumb" className="flex items-center gap-1.5 text-[11px] mb-2" style={{ color: 'var(--color-muted)' }}>
                <NavLink to="/dashboard" aria-label="Dashboard" style={{ color: 'var(--color-muted)' }}>
                    <Home className="w-3.5 h-3.5" />
                </NavLink>
                {breadcrumbs.map((item) => (
                    <span key={item} className="flex items-center gap-1.5">
                        <ChevronRight className="w-3 h-3" aria-hidden="true" />
                        <span>{item}</span>
                    </span>
                ))}
            </nav>
        )}
        <div className="flex flex-wrap items-center gap-x-3 gap-y-3">
            {Icon && <span className="workspace-icon size-9"><Icon className="size-[18px]" aria-hidden="true" /></span>}
            <div className="min-w-0 flex-1">
                {eyebrow && <p className="text-[11px] font-600 uppercase tracking-wider mb-1" style={{ color: 'var(--color-primary)' }}>{eyebrow}</p>}
                <h1>{title}</h1>
                {description && <p className="mt-1.5 max-w-3xl leading-relaxed">{description}</p>}
            </div>
            {actions && <div className="sm:ml-auto flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    </header>
);
