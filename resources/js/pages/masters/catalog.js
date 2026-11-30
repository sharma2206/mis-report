export const masters = {
    "branches": "Branch",
    "departments": "Department",
    "sub-departments": "Sub Department",
    "roles": "Role",
    "permissions": "Permission"
};
export const access = (kind, action) => `master_${kind.replaceAll('-', '_')}.${action}`;
