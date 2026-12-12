import { createRoot } from "react-dom/client";
import { Provider } from "react-redux";
import { BrowserRouter } from "react-router-dom";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { Toaster } from "react-hot-toast";
import { store } from "./store";
import { selectUser } from "./store/authSlice";
import { AppRoutes } from "./routes";
import { AuthBootstrap } from "./components/auth/AuthBootstrap";
import "../css/app.css";

const queryClient = new QueryClient({
    defaultOptions: {
        queries: {
            retry: 1,
            staleTime: 1000 * 60 * 15,
            refetchOnWindowFocus: false,
        },
    },
});

const accountKey = (user) => user ? JSON.stringify([
    user.id, user.tenant_id, user.role, user.permissions, user.assigned_branches, user.assigned_departments,
]) : null;
let activeUser = selectUser(store.getState());
let activeAccount = accountKey(activeUser);
store.subscribe(() => {
    const user = selectUser(store.getState());
    if (user === activeUser) return;
    activeUser = user;
    const nextAccount = accountKey(user);
    if (nextAccount !== activeAccount) {
        activeAccount = nextAccount;
        queryClient.clear();
    }
});

createRoot(document.getElementById("root")).render(
    <Provider store={store}>
        <QueryClientProvider client={queryClient}>
            <BrowserRouter>
                <AuthBootstrap>
                    <AppRoutes />
                </AuthBootstrap>
                <Toaster
                    position="top-right"
                    toastOptions={{
                        duration: 3500,
                        style: { fontSize: 13, fontWeight: 600 },
                    }}
                />
            </BrowserRouter>
        </QueryClientProvider>
    </Provider>,
);
