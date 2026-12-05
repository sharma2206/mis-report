import axios from "axios";
import { configureStore } from "@reduxjs/toolkit";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen } from "@testing-library/react";
import { Provider } from "react-redux";
import { MemoryRouter } from "react-router-dom";
import { afterEach, expect, it, vi } from "vitest";
import Settings from "../pages/Settings";
import report from "../store/reportSlice";

vi.mock("axios", () => ({ default: { get: vi.fn() } }));
vi.mock("../components/layout/AppLayout", () => ({
    AppLayout: ({ topbar, children }) => <>{topbar}{children}</>,
}));

afterEach(() => localStorage.removeItem("mis_dark_mode"));

function open(permissions = []) {
    const user = { name: "Test User", email: "test@example.test", role: "Viewer", permissions };
    const store = configureStore({ reducer: { auth: () => ({ user }), report } });
    render(
        <Provider store={store}>
            <QueryClientProvider client={new QueryClient()}>
                <MemoryRouter><Settings /></MemoryRouter>
            </QueryClientProvider>
        </Provider>,
    );
    return store;
}

it("updates working preferences and shows only authorized administration links", async () => {
    axios.get.mockResolvedValue({ data: { status: "ok", db: "ok", timestamp: "2026-01-01T10:00:00Z" } });
    const store = open(["scheduler.view", "master_branches.view"]);

    expect(screen.getByText("test@example.test")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: /Branch Master/ })).toHaveAttribute("href", "/admin/branches");
    expect(screen.getByRole("link", { name: /Scheduler/ })).toHaveAttribute("href", "/scheduler");
    expect(screen.queryByRole("link", { name: /Audit Logs/ })).toBeNull();
    expect(await screen.findByText("Connected")).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Dark" }));
    expect(store.getState().report.darkMode).toBe(true);
    expect(localStorage.getItem("mis_dark_mode")).toBe("true");
    fireEvent.click(screen.getByRole("button", { expanded: false }));
    fireEvent.click(screen.getByRole("button", { name: "Yesterday" }));
    expect(store.getState().report.globalPreset).toBe("yesterday");
});

it("distinguishes an unsuccessful health check from an API-reported database outage", async () => {
    axios.get.mockRejectedValueOnce(new Error("Network failure"))
        .mockResolvedValueOnce({ data: { status: "ok", db: "error" } });
    open();

    expect(await screen.findByRole("alert")).toHaveTextContent("Could not verify system health");
    fireEvent.click(screen.getByRole("button", { name: "Refresh" }));
    expect(await screen.findByText("Unavailable")).toBeInTheDocument();
    expect(screen.getByText("Operational")).toBeInTheDocument();
});
