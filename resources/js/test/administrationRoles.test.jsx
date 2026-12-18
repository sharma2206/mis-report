import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { fireEvent, render, screen, cleanup } from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import RolesPage from "../pages/Roles";
import { rbacApi } from "../services/api";

const permissions = vi.hoisted(() => new Set());
vi.mock("../hooks/usePermissions", () => ({
    usePermissions: () => ({ can: permission => permissions.has(permission) }),
}));
vi.mock("../components/layout/AppLayout", () => ({
    AppLayout: ({ topbar, children }) => <>{topbar}{children}</>,
}));
vi.mock("../services/api", () => ({
    rbacApi: {
        getRoles: vi.fn(), getStats: vi.fn(), getPermissions: vi.fn(),
        getRole: vi.fn(), getAudit: vi.fn(), updateRolePermissions: vi.fn(),
    },
}));

const role = { id: 1, name: "Test role", is_active: true, is_system: false, permission_ids: [1], branches: [] };
const response = data => Promise.resolve({ data: { data } });

beforeEach(() => {
    permissions.clear();
    vi.clearAllMocks();
    rbacApi.getRoles.mockImplementation(() => response([role]));
    rbacApi.getStats.mockImplementation(() => response({ totalRoles: 1 }));
    rbacApi.getRole.mockImplementation(() => response(role));
    rbacApi.getAudit.mockImplementation(() => response([]));
    rbacApi.getPermissions.mockImplementation(() => response([{
        slug: "reports", name: "Reports", modules: [{
            module: "reports", label: "Reports",
            permissions: [{ id: 1, action: "view" }, { id: 2, action: "custom_action" }],
        }],
    }]));
    rbacApi.updateRolePermissions.mockImplementation(() => response({}));
});

afterEach(cleanup);

async function openRole() {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(<QueryClientProvider client={client}><RolesPage /></QueryClientProvider>);
    fireEvent.click(await screen.findByRole("button", { name: permissions.has("roles.edit") ? "Manage" : "View" }));
    return screen.findByRole("checkbox", { name: "Reports custom_action" });
}

it("renders all available permissions and saves selected IDs", async () => {
    permissions.add("roles.edit");
    const custom = await openRole();
    expect(custom).toBeEnabled();
    fireEvent.click(custom);
    fireEvent.click(screen.getByRole("button", { name: "Save", exact: true }));
    expect(rbacApi.updateRolePermissions).toHaveBeenCalledWith(1, [1, 2]);
});

it("shows assigned permissions read-only for a viewer", async () => {
    const custom = await openRole();
    expect(custom).toBeDisabled();
    expect(screen.getByRole("checkbox", { name: "Reports View" })).toBeChecked();
    expect(screen.queryByRole("button", { name: "New Role" })).not.toBeInTheDocument();
});
