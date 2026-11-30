import { MasterPage, MasterForm } from "./MasterPage";

const fields = [
    ["slug","Permission code"],
    ["name","Permission name"],
    ["module","Module name"],
    ["action","Action","actions"],
    ["description","Description","textarea"],
];

function PermissionForm(props) {
    return <MasterForm {...props} fields={fields} />;
}

export default function PermissionMaster() {
    return <MasterPage kind="permissions" fields={fields} Form={PermissionForm} />;
}
