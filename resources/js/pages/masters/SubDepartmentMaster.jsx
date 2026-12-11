import { MasterPage, MasterForm } from "./MasterPage";

const fields = [
    ["code","Sub department code"],
    ["name","Sub department name"],
    ["department_id","Department","departments"],
    ["description","Description","textarea"],
];

function SubDepartmentForm(props) {
    return <MasterForm {...props} fields={fields} />;
}

export default function SubDepartmentMaster() {
    return <MasterPage kind="sub-departments" fields={fields} Form={SubDepartmentForm} />;
}
