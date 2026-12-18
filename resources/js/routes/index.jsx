import { lazy, Suspense } from "react";
import { Routes, Route, Navigate, useLocation } from "react-router-dom";
import { useSelector } from "react-redux";
import { selectUser } from "../store/authSlice";
import { hasAnyPermission } from "../utils/authorization";

import Login from "../pages/Login";

import { applicationPages, landingPath } from "./navigation";
import { useAuth } from "../hooks/useAuth";
const HospitalMaster = lazy(() => import("../pages/masters/HospitalMaster"));
const BranchMaster = lazy(() => import("../pages/masters/BranchMaster"));
const DepartmentMaster = lazy(() => import("../pages/masters/DepartmentMaster"));
const SubDepartmentMaster = lazy(() => import("../pages/masters/SubDepartmentMaster"));
const RoleMaster = lazy(() => import("../pages/masters/RoleMaster"));
const PermissionMaster = lazy(() => import("../pages/masters/PermissionMaster"));

const Dashboard = lazy(() => import("../pages/Dashboard"));
const ImportCenter = lazy(() => import("../pages/ImportCenter"));
const ReportCenter = lazy(() => import("../pages/ReportCenter"));
const MISReport = lazy(() => import("../pages/MISReport"));
const BRMReport = lazy(() => import("../pages/BRMReport"));
const BusinessReview = lazy(() => import("../pages/BusinessReview"));
const Financial = lazy(() => import("../pages/Financial"));
const Operational = lazy(() => import("../pages/Operational"));
const Doctors = lazy(() => import("../pages/Doctors"));
const Roles = lazy(() => import("../pages/Roles"));
const Users = lazy(() => import("../pages/Users"));
const Departments = lazy(() => import("../pages/Departments"));
const Surgery = lazy(() => import("../pages/Surgery"));
const Laboratory = lazy(() => import("../pages/Laboratory"));
const Radiology = lazy(() => import("../pages/Radiology"));
const Pharmacy = lazy(() => import("../pages/Pharmacy"));
const AuditLogs = lazy(() => import("../pages/AuditLogs"));
const Notifications = lazy(() => import("../pages/Notifications"));
const Scheduler = lazy(() => import("../pages/Scheduler"));
const Settings = lazy(() => import("../pages/Settings"));
const BranchComparison = lazy(() => import("../pages/BranchComparison"));
const PatientAnalytics = lazy(() => import("../pages/PatientAnalytics"));
const PatientRegistration = lazy(() => import("../pages/PatientRegistration"));
const EncounterAnalytics = lazy(() => import("../pages/EncounterAnalytics"));
const PaymentAnalytics = lazy(() => import("../pages/PaymentAnalytics"));

const pageComponents = {
    "/admin/hospitals": HospitalMaster,
    "/admin/branches": BranchMaster,
    "/admin/departments": DepartmentMaster,
    "/admin/sub-departments": SubDepartmentMaster,
    "/admin/roles": RoleMaster,
    "/admin/permissions": PermissionMaster,
    "/dashboard": Dashboard,
    "/import": ImportCenter,
    "/reports": ReportCenter,
    "/mis": MISReport,
    "/brm": BRMReport,
    "/business-review": BusinessReview,
    "/financial": Financial,
    "/operational": Operational,
    "/doctors": Doctors,
    "/roles": Roles,
    "/users": Users,
    "/departments": Departments,
    "/surgery": Surgery,
    "/laboratory": Laboratory,
    "/radiology": Radiology,
    "/pharmacy": Pharmacy,
    "/audit-logs": AuditLogs,
    "/notifications": Notifications,
    "/scheduler": Scheduler,
    "/settings": Settings,
    "/branch-comparison": BranchComparison,
    "/patient-analytics": PatientAnalytics,
    "/patient-registration": PatientRegistration,
    "/encounter-analytics": EncounterAnalytics,
    "/payment-analytics": PaymentAnalytics,
};

const PageLoader = () => (
    <div role="status" aria-label="Loading page" className="grid min-h-dvh place-items-center bg-slate-50">
        <div className="h-8 w-8 rounded-full border-4 border-blue-200 border-t-blue-600 motion-safe:animate-spin" />
    </div>
);

function AccessDenied() {
    const { logout } = useAuth();

    return (
        <main className="grid min-h-dvh place-items-center bg-slate-50 p-6">
            <section className="workspace-panel w-full max-w-md space-y-4 p-6 text-center">
                <h1 className="text-xl font-semibold">No workspace access</h1>
                <p className="text-sm">Ask your application administrator to assign access to a report or workspace.</p>
                <button type="button" className="workspace-control mx-auto" onClick={logout}>Sign out</button>
            </section>
        </main>
    );
}

export const ProtectedRoute = ({ children, permission }) => {
    const user = useSelector(selectUser);
    const { pathname } = useLocation();

    if (!user) return <Navigate to="/login" replace />;

    if (permission && !hasAnyPermission(user, ...permission.split("|"))) {
        const home = landingPath(user);
        return pathname === home ? <AccessDenied /> : <Navigate to={home} replace />;
    }

    return children;
};

function WorkspaceHome() {
    const user = useSelector(selectUser);
    return <Navigate to={landingPath(user)} replace />;
}

export const AppRoutes = () => (
    <Routes>
        {applicationPages.map(({ path, permission }) => {
            const Page = pageComponents[path];
            const route = path === "/business-review" ? path + "/:section?" : path;
            return (
                <Route key={path} path={route} element={
                    <ProtectedRoute permission={permission}>
                        <Suspense fallback={<PageLoader />}><Page /></Suspense>
                    </ProtectedRoute>
                } />
            );
        })}
        <Route path="/login" element={<Login />} />
        <Route path="/access-denied" element={<ProtectedRoute><AccessDenied /></ProtectedRoute>} />
        <Route path="/upload" element={<Navigate to="/import" replace />} />
        <Route path="/" element={<WorkspaceHome />} />
        <Route path="*" element={<WorkspaceHome />} />
    </Routes>
);
