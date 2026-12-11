import React from "react";

export const FilterToolbar = ({ children, actions, className = "" }) => (
    <section className={`enterprise-filter-toolbar ${className}`}>
        <div className="enterprise-filter-controls">{children}</div>
        {actions && <div className="enterprise-filter-actions">{actions}</div>}
    </section>
);
