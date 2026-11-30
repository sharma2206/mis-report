import { MasterPage, MasterForm } from "./MasterPage";

const fields = [
    ["code","Department code"],
    ["name","Department name"],
    ["description","Description","textarea"],
];

function DepartmentForm(props) {
    return <MasterForm {...props} fields={fields} />;
}

export default function DepartmentMaster() {
    return <MasterPage kind="departments" fields={fields} Form={DepartmentForm} />;
}
