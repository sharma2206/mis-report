import React from "react";

export const PageContainer = ({ children, className = "" }) => (
    <main
        className={`enterprise-page mx-auto w-full max-w-[1600px] px-4 py-4 sm:px-5 sm:py-5 ${className}`}
    >
        {children}
    </main>
);
