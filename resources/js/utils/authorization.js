export function normalizePermissions(user) {
    const raw = Array.isArray(user?.permissions) ? user.permissions : [];
    return [
        ...new Set(
            raw.filter((item) => typeof item === "string" && item.trim()),
        ),
    ];
}

export function hasPermission(user, permission) {
    if (!user) return false;
    const permissions = normalizePermissions(user);
    const target = String(permission || "").trim();
    if (!target) return false;

    if (permissions.includes("*") || permissions.includes(target)) return true;

    const module = target.split(".")[0];
    return permissions.includes(`${module}.*`);
}

export function hasAnyPermission(user, ...permissions) {
    return permissions.some((permission) => hasPermission(user, permission));
}
