import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import AuditLogs from "../pages/AuditLogs";
import { auditLogsApi } from "../services/api";

vi.mock("react-redux", () => ({ useSelector: () => "synthetic-token" }));
vi.mock("../hooks/useBranches", () => ({
    useBranches: () => ({ branches: [{ key: "test-branch", label: "Test Branch" }] }),
}));
vi.mock("../components/layout/AppLayout", () => ({
    AppLayout: ({ topbar, children }) => <>{topbar}{children}</>,
}));
vi.mock("../services/api", () => ({
    auditLogsApi: { list: vi.fn(), events: vi.fn() },
}));
afterEach(cleanup);

it("shows readable activity and sends branch and event filters to the server", async () => {
    auditLogsApi.events.mockResolvedValue({ data: { data: ["failed_login"] } });
    auditLogsApi.list.mockResolvedValue({ data: {
        success: true,
        data: [{ id: 1, event: "failed_login", created_at: "2026-06-15T10:00:00Z", user: null, branch: "test-branch" }],
        meta: { total: 1, per_page: 50, current_page: 1, last_page: 1 },
    } });
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(<QueryClientProvider client={client}><AuditLogs /></QueryClientProvider>);
    expect(await screen.findByText("failed login")).toHaveClass("text-red-700");
    fireEvent.change(screen.getByRole("combobox", { name: "Branch" }), { target: { value: "test-branch" } });
    fireEvent.change(screen.getByRole("combobox", { name: "Search events" }), { target: { value: "failed_login" } });
    await waitFor(() => expect(auditLogsApi.list).toHaveBeenLastCalledWith({
        branch: "test-branch", event: "failed_login", page: 1, per_page: 50,
    }));
});
