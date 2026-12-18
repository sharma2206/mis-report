import { configureStore } from "@reduxjs/toolkit";
import { fireEvent, render, screen } from "@testing-library/react";
import { Provider } from "react-redux";
import { MemoryRouter, useLocation } from "react-router-dom";
import { describe, expect, it, vi } from "vitest";
import { Sidebar } from "../components/layout/Sidebar";
import authReducer, { setCredentials } from "../store/authSlice";
import reportReducer from "../store/reportSlice";

function CurrentPath() {
    return <output aria-label="Current page">{useLocation().pathname}</output>;
}

function renderSidebar({ isMobile = false } = {}) {
    const store = configureStore({ reducer: { auth: authReducer, report: reportReducer } });
    store.dispatch(setCredentials({ user: {
        id: 1,
        permissions: ["dashboard.view", "master_branches.view", "master_departments.view", "report_center.view", "operational.view"],
    } }));
    const closeMobileMenu = vi.fn();

    render(
        <Provider store={store}>
            <MemoryRouter initialEntries={["/dashboard"]}>
                <Sidebar isMobile={isMobile} mobileOpen closeMobileMenu={closeMobileMenu} />
                <CurrentPath />
            </MemoryRouter>
        </Provider>,
    );

    return closeMobileMenu;
}

describe("Sidebar master data links", () => {
    it("shows permitted setup pages directly from the dashboard", () => {
        renderSidebar();

        expect(screen.getByRole("link", { name: "Branches" })).toHaveAttribute("href", "/admin/branches");
        expect(screen.getByRole("link", { name: "Departments" })).toHaveAttribute("href", "/admin/departments");
        expect(screen.queryByRole("link", { name: "Role Definitions" })).not.toBeInTheDocument();
        expect(screen.queryByRole("button", { name: /masters/i })).not.toBeInTheDocument();

        expect(screen.queryByRole("link", { name: "Report Center" })).not.toBeInTheDocument();
        expect(screen.getByRole("link", { name: "Hospital Operations" })).toHaveAttribute("href", "/operational");

        fireEvent.change(screen.getByRole("searchbox"), { target: { value: "master" } });

        expect(screen.getByRole("link", { name: "Branches" })).toBeInTheDocument();
        expect(screen.queryByRole("link", { name: "Dashboard" })).not.toBeInTheDocument();
    });

    it("navigates directly and closes the mobile drawer", () => {
        const closeMobileMenu = renderSidebar({ isMobile: true });

        fireEvent.click(screen.getByRole("link", { name: "Departments" }));

        expect(screen.getByLabelText("Current page")).toHaveTextContent("/admin/departments");
        expect(closeMobileMenu).toHaveBeenCalledOnce();
    });
});
