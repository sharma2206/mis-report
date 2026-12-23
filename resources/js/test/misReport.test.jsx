import { expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import MISReport from "../pages/MISReport";
import { analyticsApi, misApi } from "../services/api";

vi.mock("react-redux", () => ({
    useSelector: (selector) => selector({ auth: { user: { id: 1 } }, report: { globalTo: "2026-12-20" } }),
}));
vi.mock("../hooks/usePageBranch", () => ({
    usePageBranch: () => ({ branch: "chromepet", setBranch: vi.fn() }),
}));
vi.mock("../hooks/useBranches", () => ({
    useBranches: () => ({ branches: [{ key: "chromepet", label: "Chromepet" }] }),
}));
vi.mock("../hooks/usePermissions", () => ({
    usePermissions: () => ({ canAny: () => false }),
}));
vi.mock("../components/layout/AppLayout", () => ({
    AppLayout: ({ children }) => <>{children}</>,
}));
vi.mock("../components/ui/EChart", () => ({ default: () => <div /> }));
vi.mock("../services/api", () => ({
    misApi: { show: vi.fn() },
    analyticsApi: { dailyTrend: vi.fn() },
}));

it("loads the selected MIS date automatically and shows the package revenue transfer", async () => {
    misApi.show.mockResolvedValue({ data: { success: true, data: {
        sales: { ftd: { ph: 5000, ip: 15000 }, mtd: { ph: 7000, ip: 13000 } },
        pkg_adjustment: { ftd: 5000, mtd: 7000 },
    } } });
    analyticsApi.dailyTrend.mockResolvedValue({ data: { success: true, data: [] } });
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const { container } = render(<QueryClientProvider client={client}><MISReport /></QueryClientProvider>);
    await screen.findByText("Package Adjustment");
    expect(misApi.show).toHaveBeenCalledWith("chromepet", "2026-12-20");
    expect(screen.getByText("+₹5,000")).toBeInTheDocument();
    expect(screen.getByText("₹-5,000")).toBeInTheDocument();
    fireEvent.change(container.querySelector('input[type="date"]'), { target: { value: "2026-12-19" } });
    await waitFor(() => expect(misApi.show).toHaveBeenCalledWith("chromepet", "2026-12-19"));
});
