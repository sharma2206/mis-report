import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import ReportCenter from "../pages/ReportCenter";
import { misApi } from "../services/api";
import { triggerDownload } from "../utils/download";

const permissions = vi.hoisted(() => new Set());
vi.mock("../hooks/usePermissions", () => ({
    usePermissions: () => ({ can: (permission) => permissions.has(permission) }),
}));
vi.mock("../hooks/usePageBranch", () => ({
    usePageBranch: () => ({ branch: "pilot", branches: [{ key: "pilot", label: "Pilot" }], setBranch: vi.fn() }),
}));
vi.mock("react-redux", () => ({
    useSelector: (selector) => selector({ report: { globalFrom: "2026-01-01", globalTo: "2026-01-31" } }),
}));
vi.mock("../components/layout/AppLayout", () => ({
    AppLayout: ({ topbar, children }) => <>{topbar}{children}</>,
}));
vi.mock("../services/api", () => ({
    misApi: { emailReport: vi.fn(), exportBrm: vi.fn(), exportExcel: vi.fn(), exportPdf: vi.fn(), exportCsv: vi.fn() },
}));
vi.mock("../utils/download", () => ({ triggerDownload: vi.fn((fetch) => fetch()) }));

function open(...allowed) {
    allowed.forEach((permission) => permissions.add(permission));
    render(<MemoryRouter><ReportCenter /></MemoryRouter>);
}

beforeEach(() => {
    permissions.clear();
    vi.clearAllMocks();
});
afterEach(cleanup);

it("shows authorized reports and supported actions only", () => {
    open("mis_report.view", "mis_report.print", "operational.view");
    expect(screen.queryByRole("heading", { name: "BRM Report (Doctor-wise)" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Download Daily MIS Report as Excel" })).toBeNull();
    expect(screen.getByRole("button", { name: "Download Daily MIS Report as PDF" })).toBeEnabled();
    expect(screen.queryByRole("heading", { name: "Month-to-Date MIS Report" })).toBeNull();
    expect(screen.getByRole("link", { name: "Open Bed Occupancy Report" })).toHaveAttribute("href", "/operational?tab=beds");
    fireEvent.click(screen.getByRole("button", { name: "Scheduled" }));
    expect(screen.queryByRole("link", { name: "Open Bed Occupancy Report" })).toBeNull();
});

it("queues email for the selected report date and recipient without downloading", async () => {
    open("mis_report.view", "mis_report.email");
    fireEvent.click(screen.getByRole("button", { name: "Email Daily MIS Report" }));
    fireEvent.change(screen.getByRole("textbox", { name: "Recipient for Daily MIS Report" }), { target: { value: "tester@example.test" } });
    fireEvent.click(screen.getByRole("button", { name: "Queue email" }));

    expect(await screen.findByText("Report email queued.")).toBeInTheDocument();
    expect(misApi.emailReport).toHaveBeenCalledWith("pilot", "2026-01-31", "tester@example.test");
    expect(triggerDownload).not.toHaveBeenCalled();
});

it("validates the BRM range and uses the selected dates for Excel", () => {
    open("brm_report.view", "brm_report.export");
    const download = screen.getByRole("button", { name: "Download BRM Report (Doctor-wise) as Excel" });
    fireEvent.change(screen.getByLabelText("BRM start date"), { target: { value: "2026-02-01" } });
    expect(download).toBeDisabled();
    fireEvent.change(screen.getByLabelText("BRM start date"), { target: { value: "2026-01-15" } });
    fireEvent.click(download);
    expect(misApi.exportBrm).toHaveBeenCalledWith("pilot", "2026-01-15", "2026-01-31");
});
