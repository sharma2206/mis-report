import { useSelector } from "react-redux";
import { selectUser } from "../store/authSlice";
import {
    hasPermission,
    hasAnyPermission,
} from "../utils/authorization";

export function usePermissions() {
    const user = useSelector(selectUser);

    const can = (permission) => hasPermission(user, permission);
    const canAny = (...permissionList) =>
        hasAnyPermission(user, ...permissionList);
    return { can, canAny };
}
