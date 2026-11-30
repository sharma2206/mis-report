import { MasterPage, MasterForm } from "./MasterPage";

const fields = [
    ["slug","Role code"],
    ["name","Role name"],
    ["description","Description","textarea"],
    ["permission_ids","Assign permissions","permissions"],
];

function RoleForm(props) {
    return <MasterForm {...props} fields={fields} />;
}

export default function RoleMaster() {
    return <MasterPage kind="roles" fields={fields} Form={RoleForm} />;
}
