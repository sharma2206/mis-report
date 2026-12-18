import { afterEach, expect, it, vi } from "vitest";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import DepartmentMaster from "../pages/masters/DepartmentMaster";
import RoleMaster from "../pages/masters/RoleMaster";
import BranchMaster from "../pages/masters/BranchMaster";
import HospitalMaster from "../pages/masters/HospitalMaster";
import api from "../services/api";

const permissions = vi.hoisted(() => new Set());
vi.mock("react-redux", () => ({useSelector: () => ({id: 1, tenant_id: 2}), useDispatch: () => vi.fn()}));
vi.mock("../hooks/usePermissions", () => ({usePermissions: () => ({can: key => permissions.has(key)})}));
vi.mock("../components/layout/AppLayout", () => ({AppLayout: ({children}) => <main>{children}</main>}));
vi.mock("../services/api", () => ({default: {request: vi.fn(), get: vi.fn()}}));
afterEach(() => {permissions.clear(); vi.resetAllMocks();});

function open(Page, options = {}, records = []) {
    api.request.mockImplementation(async ({url}) => ({
        data: url.endsWith("/options") ? options
            : records.find(record => url.endsWith(`/${record.id}`)) ?? {data: records, last_page: 1, total: records.length},
    }));
    api.get.mockResolvedValue({data: {data: {id: 1}}});
    render(<QueryClientProvider client={new QueryClient()}><Page /></QueryClientProvider>);
}

it("shows read-only records to a viewer", async () => {
    open(DepartmentMaster);
    expect(await screen.findByText("No matching records")).toBeInTheDocument();
    expect(screen.queryByRole("button", {name:"Add new"})).toBeNull();
});

it("shows branch details including zero beds and offers only permitted row actions", async () => {
    const branch = {
        id: 3, key: "west", name: "West Branch", is_active: true, bed_count: 0,
        hospital: { id: 4, name: "Central Hospital" }, city: "Chennai", state: "Tamil Nadu",
        address: "West Campus", contact_number: "5550100", email: "west@example.test",
    };
    permissions.add("master_branches.edit");
    open(BranchMaster, {hospitals: [branch.hospital]}, [branch]);

    expect(await screen.findByRole("cell", {name: "Central Hospital"})).toBeInTheDocument();
    expect(screen.getByRole("cell", {name: "0"})).toBeInTheDocument();
    expect(screen.getByText("West Campus")).toBeInTheDocument();
    expect(screen.getByText("west@example.test")).toBeInTheDocument();
    expect(screen.getByRole("button", {name: "Deactivate West Branch"})).toBeEnabled();
    expect(screen.queryByRole("button", {name: "Delete West Branch"})).toBeNull();

    fireEvent.click(screen.getByRole("button", {name: "Edit West Branch"}));
    expect(await screen.findByRole("spinbutton", {name: "Bed count"})).toHaveValue(0);
});

it("validates required fields and posts a department to its master endpoint", async () => {
    permissions.add("master_departments.create");
    open(DepartmentMaster);
    fireEvent.click(screen.getByRole("button", {name:"Add new"}));
    fireEvent.click(await screen.findByRole("button", {name:"Save"}));
    expect(await screen.findAllByText("This field is required.")).toHaveLength(2);
    fireEvent.change(screen.getByLabelText("Department code"), {target: {value:"LAB"}});
    fireEvent.change(screen.getByLabelText("Department name"), {target: {value:"Laboratory"}});
    fireEvent.click(screen.getByRole("button", {name:"Save"}));
    await waitFor(() => expect(api.request).toHaveBeenCalledWith(expect.objectContaining({
        url:"/api/admin/departments", method:"post", data:expect.objectContaining({code:"LAB",name:"Laboratory",is_active:"1"}),
    })));
});

it("shows hospital branch counts and prevents deleting a hospital with branches", async () => {
    permissions.add("master_hospitals.delete");
    open(HospitalMaster, {}, [{ id: 7, slug: "central", name: "Central Hospital", timezone: "Asia/Kolkata", currency: "INR", branches_count: 2, is_active: true }]);
    expect(await screen.findByRole("cell", { name: "2" })).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Delete Central Hospital" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("2 assigned branches");
    expect(screen.getByRole("button", { name: "Confirm" })).toBeDisabled();
});

it("selects and clears permission groups on the role form", async () => {
    permissions.add("master_roles.create");
    permissions.add("lab.view");
    open(RoleMaster, {permissions:[{id: 5, module:"Lab", name:"View laboratory", slug:"lab.view", is_active:true}]});
    fireEvent.click(screen.getByRole("button", {name:"Add new"}));
    const checkbox = await screen.findByRole("checkbox", {name:"View laboratory"});
    fireEvent.click(screen.getByText("Select all"));
    expect(checkbox).toBeChecked();
    fireEvent.click(screen.getByText("Deselect all"));
    expect(checkbox).not.toBeChecked();
});
