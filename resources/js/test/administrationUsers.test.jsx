import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { cleanup, fireEvent, render, screen, within, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import UsersPage from "../pages/Users";
import { usersApi, rbacApi } from "../services/api";

const permissions = vi.hoisted(() => new Set());
vi.mock("../hooks/usePermissions", () => ({
    usePermissions: () => ({ can: permission => permissions.has(permission) }),
}));
vi.mock("../components/layout/AppLayout", () => ({
    AppLayout: ({ topbar, children }) => <>{topbar}{children}</>,
}));
vi.mock("../services/api", () => ({
    usersApi: {
        list: vi.fn(), stats: vi.fn(), select: vi.fn(), get: vi.fn(),
        loginLogs: vi.fn(), bulk: vi.fn(),
    },
    rbacApi: { getRoles: vi.fn() },
}));

const user = { id: 8, name: "Synthetic account", email: "test@example.test", role: "viewer", status: "active", is_active: true, branch: null, employment_status: null };
const result = data => Promise.resolve({ data: { data } });
beforeEach(() => {
    permissions.clear();
    vi.clearAllMocks();
    usersApi.list.mockResolvedValue({ data: { data: [user], meta: { total: 1, per_page: 20, current_page: 1, last_page: 1 } } });
    usersApi.stats.mockImplementation(() => result({ total: 1 }));
    usersApi.select.mockImplementation(() => result([]));
    usersApi.get.mockImplementation(() => result(user));
    usersApi.loginLogs.mockImplementation(() => result([]));
    usersApi.bulk.mockImplementation(() => result({ failed: 0 }));
    rbacApi.getRoles.mockImplementation(() => result([]));
});
afterEach(cleanup);

function open() {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(<QueryClientProvider client={client}><UsersPage /></QueryClientProvider>);
}

it("opens an unassigned account in a read-only profile", async () => {
    open();
    fireEvent.click(await screen.findByRole("button", { name: "View" }));
    const dialog = screen.getByRole("dialog", { name: "User Profile" });
    expect(await within(dialog).findByText("Synthetic account")).toBeInTheDocument();
    expect(within(dialog).queryByRole("button", { name: "Edit" })).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "New User" })).not.toBeInTheDocument();
});

it("requires confirmation before applying a bulk account action", async () => {
    permissions.add("users.edit");
    open();
    fireEvent.click(await screen.findByRole("checkbox", { name: "Select Synthetic account" }));
    fireEvent.change(screen.getByRole("combobox", { name: "Bulk action" }), { target: { value: "lock" } });
    fireEvent.click(screen.getByRole("button", { name: "Apply" }));
    expect(usersApi.bulk).not.toHaveBeenCalled();
    fireEvent.click(within(screen.getByRole("dialog", { name: "Confirm bulk action" })).getByRole("button", { name: "Confirm" }));
    await waitFor(() => expect(usersApi.bulk).toHaveBeenCalledWith({ action: "lock", user_ids: [8] }));
});
