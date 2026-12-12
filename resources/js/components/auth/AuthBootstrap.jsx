import { useEffect, useState } from "react";
import { useDispatch, useSelector } from "react-redux";
import { authApi } from "../../services/api";
import {
    clearCredentials,
    selectAuthInitialized,
    setCredentials,
} from "../../store/authSlice";

let bootstrapPromise;

const verifySession = () => {
    bootstrapPromise ??= authApi.me().finally(() => { bootstrapPromise = undefined; });
    return bootstrapPromise;
};

export const AuthBootstrap = ({ children }) => {
    const dispatch = useDispatch();
    const initialized = useSelector(selectAuthInitialized);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (initialized || failed) return;

        let active = true;
        verifySession()
            .then(({ data }) => {
                if (!active) return;
                if (data?.data) dispatch(setCredentials({ user: data.data }));
                else setFailed(true);
            })
            .catch((error) => {
                if (!active) return;
                if (error?.response?.status === 401) {
                    dispatch(clearCredentials());
                } else {
                    setFailed(true);
                }
            });

        return () => {
            active = false;
        };
    }, [dispatch, initialized, failed]);

    if (!initialized) {
        if (failed) {
            return (
                <main className="grid min-h-dvh place-items-center bg-slate-50 p-6">
                    <section className="workspace-panel w-full max-w-sm space-y-4 p-6 text-center">
                        <p role="alert" className="text-sm">Your session could not be verified.</p>
                        <button type="button" className="workspace-control mx-auto" onClick={() => setFailed(false)}>
                            Retry connection
                        </button>
                    </section>
                </main>
            );
        }

        return (
            <div className="flex items-center justify-center h-screen bg-slate-50" role="status" aria-label="Checking session">
                <div className="w-8 h-8 border-4 border-blue-200 border-t-blue-600 rounded-full animate-spin" />
            </div>
        );
    }

    return children;
};
