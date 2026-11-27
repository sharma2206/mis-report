import { useEffect } from "react";
import { useDispatch, useSelector } from "react-redux";
import { authApi } from "../../services/api";
import {
    clearCredentials,
    finishAuthBootstrap,
    selectAuthInitialized,
    setCredentials,
} from "../../store/authSlice";

let bootstrapPromise;

const verifySession = () => {
    bootstrapPromise ??= authApi.me();
    return bootstrapPromise;
};

export const AuthBootstrap = ({ children }) => {
    const dispatch = useDispatch();
    const initialized = useSelector(selectAuthInitialized);

    useEffect(() => {
        if (initialized) return;

        let active = true;
        verifySession()
            .then(({ data }) => {
                if (active && data?.data) {
                    dispatch(setCredentials({ user: data.data }));
                }
            })
            .catch((error) => {
                if (active && error?.response?.status === 401) {
                    dispatch(clearCredentials());
                }
            })
            .finally(() => {
                if (active) dispatch(finishAuthBootstrap());
            });

        return () => {
            active = false;
        };
    }, [dispatch, initialized]);

    if (!initialized) {
        return (
            <div className="flex items-center justify-center h-screen bg-slate-50" role="status" aria-label="Checking session">
                <div className="w-8 h-8 border-4 border-blue-200 border-t-blue-600 rounded-full animate-spin" />
            </div>
        );
    }

    return children;
};
