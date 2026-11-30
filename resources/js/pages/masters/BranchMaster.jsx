import { MasterPage, MasterForm } from "./MasterPage";

const fields = [
    ["key","Branch code"],
    ["name","Branch name"],
    ["hospital_id","Hospital","hospitals"],
    ["address","Address","textarea"],
    ["city","City"],
    ["state","State"],
    ["contact_number","Contact number","tel"],
    ["email","Email","email"],
];

function BranchForm(props) {
    return <MasterForm {...props} fields={fields} />;
}

export default function BranchMaster() {
    return <MasterPage kind="branches" fields={fields} Form={BranchForm} />;
}
