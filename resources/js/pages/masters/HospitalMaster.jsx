import { MasterForm, MasterPage } from "./MasterPage";

const fields = [
    ["slug", "Hospital code"],
    ["name", "Hospital name"],
    ["timezone", "Time zone"],
    ["currency", "Currency code"],
];

const tableFields = [...fields, ["branches_count", "Branches"]];

function HospitalForm(props) {
    return <MasterForm {...props} fields={fields} />;
}

export default function HospitalMaster() {
    return <MasterPage kind="hospitals" fields={fields} tableFields={tableFields} Form={HospitalForm} />;
}
