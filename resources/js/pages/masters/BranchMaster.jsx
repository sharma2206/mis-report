import { MasterPage, MasterForm } from "./MasterPage";

const fields = [
    ["key","Branch code"],
    ["name","Branch name"],
    ["hospital_id","Hospital","hospitals"],
    ["bed_count","Bed count","number"],
    ["address","Address","textarea"],
    ["city","City"],
    ["state","State"],
    ["contact_number","Contact number","tel"],
    ["email","Email","email"],
];

const tableFields = [
    ["key", "Branch code"],
    ["name", "Branch name"],
    ["hospital_id", "Hospital", "hospitals"],
    ["bed_count", "Beds"],
    ["city", "Location", undefined, (row) => (
        <BranchDetails primary={[row.city, row.state].filter(Boolean).join(", ")} secondary={row.address} />
    )],
    ["contact_number", "Contact", undefined, (row) => (
        <BranchDetails primary={row.contact_number} secondary={row.email} />
    )],
];

function BranchDetails({ primary, secondary }) {
    if (!primary && !secondary) return "—";

    return <div className="min-w-36 break-words">
        {primary && <div>{primary}</div>}
        {secondary && <div className={primary ? "text-xs text-[var(--color-text-secondary)]" : undefined}>{secondary}</div>}
    </div>;
}

function BranchForm(props) {
    return <MasterForm {...props} fields={fields} />;
}

export default function BranchMaster() {
    return <MasterPage kind="branches" fields={fields} tableFields={tableFields} Form={BranchForm} />;
}
