import { useState } from "react";
import { Link, useParams, useSearchParams, Navigate } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useSelector } from "react-redux";
import { AppLayout } from "../components/layout/AppLayout";
import client, { branchesApi } from "../services/api";
import { usePermissions } from "../hooks/usePermissions";
import ReviewFilters from "../components/business-review/ReviewFilters";
import { ReportGlobalFilters } from "../components/ui/ReportGlobalFilters";
import { selectGlobalFrom, selectGlobalTo } from "../store/reportSlice";
import { ReviewReports } from "../components/business-review/ReviewReports";
import ReviewWorkflows from "../components/business-review/ReviewWorkflows";
import { PageHeader } from "../components/ui/PageHeader";
import { FilterToolbar } from "../components/ui/FilterToolbar";
import { Button } from "../components/ui/Button";

const modules = {
    overview: "Executive overview",
    revenue: "Group revenue",
    targets: "Target vs achievement",
    branches: "Branch performance",
    specialities: "Speciality performance",
    ip: "IP analytics",
    op: "OP analytics",
    er: "ER analytics",
    "operational-kpis": "Operational KPIs",
    mri: "MRI analytics",
    collections: "Collections and outstanding",
    "brm-actions": "Minutes and actions",
    reconciliation: "Data reconciliation",
};
const base = "/business-review/";
export default function BusinessReview() {
    const { section = "overview" } = useParams(),
        [params, setParams] = useSearchParams();
    const from = useSelector(selectGlobalFrom);
    const to = useSelector(selectGlobalTo);
    const filters = { from, to, ...Object.fromEntries(params) };
    const [page, setPage] = useState(1),
        [pageSize, setPageSize] = useState(50),
        [exporting, setExporting] = useState(""),
        [error, setError] = useState("");
    const { can } = usePermissions(),
        user = useSelector((state) => state.auth.user),
        cache = useQueryClient();
    const identity = [
        user?.tenant_id,
        user?.id,
        user?.branches,
        user?.departments,
        user?.permissions,
    ];
    const workflow = ["brm-actions", "reconciliation"].includes(section);
    const branches = useQuery({
        queryKey: ["brm-branches", identity],
        queryFn: () => branchesApi.list().then((r) => r.data.data),
    });
    const report = useQuery({
        queryKey: ["business-review", identity, section, filters, page, pageSize],
        enabled: !!modules[section],
        staleTime: 0,
        queryFn: () =>
            client
                .get(base + section, { params: { ...filters, page, per_page: pageSize } })
                .then((r) => r.data.data || r.data),
    });
    const refresh = () =>
        cache.invalidateQueries({ queryKey: ["business-review"] });
    function change(next) {
        const updated = { ...Object.fromEntries(params), ...next };
        Object.keys(updated).forEach((k) => {
            if (!updated[k]) delete updated[k];
        });
        setParams(updated, { replace: true });
        setPage(1);
    }
    async function download(format) {
        setExporting(format);
        setError("");
        try {
            const { data } = await client.post(
                base + "exports/" + section,
                { format },
                { params: filters },
            );
            for (let attempt = 0; attempt < 180; attempt++) {
                const res = await client.get(base + "exports/" + data.ticket, {
                    params: filters,
                    responseType: "blob",
                });
                if (res.status === 202) {
                    await new Promise((resolve) => setTimeout(resolve, 1500));
                    continue;
                }
                const a = document.createElement("a"),
                    url = URL.createObjectURL(res.data);
                a.href = url;
                a.download = section + "-" + filters.to + "." + format;
                a.click();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
                return;
            }
            throw new Error(
                "Export is still queued. Check the reporting queue worker.",
            );
        } catch (e) {
            setError(e.message);
        } finally {
            setExporting("");
        }
    }
    if (!modules[section]) return <Navigate to="/business-review" replace />;
    return (
        <AppLayout topbar={<ReportGlobalFilters showBranch={false} />}>
            <main className="mx-auto max-w-screen-2xl space-y-4 p-4 md:p-6">
                <PageHeader
                    eyebrow="BRM analytics"
                    title="Business Review"
                    description={`${modules[section]} · ${filters.from} – ${filters.to}`}
                    breadcrumbs={[
                        "Reports",
                        "Business Review",
                        modules[section],
                    ]}
                />
                <nav
                    aria-label="Business review reports"
                    className="flex gap-2 overflow-x-auto rounded-[var(--radius-panel)] border border-[var(--color-border)] bg-[var(--color-surface)] p-1.5 scrollbar-none"
                >
                    {Object.entries(modules).map(([key, name]) => (
                        <Link
                            key={key}
                            onClick={() => setPage(1)}
                            to={{
                                pathname: base + key,
                                search: params.toString(),
                            }}
                            aria-current={key === section ? "page" : undefined}
                            className={
                                "whitespace-nowrap rounded-md px-3 py-2 text-[12px] font-700 " +
                                (key === section
                                    ? "bg-[var(--color-primary)] text-white"
                                    : "text-[var(--color-text-secondary)] hover:bg-[var(--color-surface-secondary)]")
                            }
                        >
                            {name}
                        </Link>
                    ))}
                </nav>
                <FilterToolbar
                    actions={
                        can("brm_report.export") ? (
                            <>
                                {["xlsx", "pdf"].map((x) => (
                                    <Button
                                        key={x}
                                        size="sm"
                                        variant="secondary"
                                        disabled={!!exporting}
                                        onClick={() => download(x)}
                                    >
                                        {exporting === x
                                            ? "Preparing…"
                                            : "Export " +
                                              (x === "xlsx" ? "Excel" : "PDF")}
                                    </Button>
                                ))}
                            </>
                        ) : null
                    }
                >
                    <ReviewFilters
                        filters={filters}
                        branches={branches.data || []}
                        workflow={workflow}
                        onChange={change}
                    />
                    {(params.has("from") || params.has("to")) && (
                        <Button type="button" onClick={() => change({ from: "", to: "" })}>
                            Use global dates
                        </Button>
                    )}
                </FilterToolbar>
                {error && (
                    <p
                        role="alert"
                        className="rounded-lg border border-red-200 bg-red-50 p-3 text-[13px] text-[var(--color-danger)]"
                    >
                        {error}
                    </p>
                )}
                {report.isPending ? (
                    <div
                        role="status"
                        className="animate-pulse rounded-lg bg-slate-100 p-6"
                    >
                        Loading report…
                    </div>
                ) : report.isError ? (
                    <div role="alert">
                        {report.error.response?.data?.message ||
                            report.error.message}{" "}
                        <button onClick={() => report.refetch()}>Retry</button>
                    </div>
                ) : (
                    <>
                        {report.data.period_note && (
                            <p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm">
                                {report.data.period_note}
                            </p>
                        )}
                        {section === "targets" && (
                            <label>
                                Target metric{" "}
                                <select
                                    value={
                                        filters.target_metric || "net_revenue"
                                    }
                                    onChange={(e) =>
                                        change({
                                            target_metric: e.target.value,
                                        })
                                    }
                                >
                                    {report.data.target_metrics.map(
                                        (metric) => (
                                            <option key={metric} value={metric}>
                                                {metric.replaceAll("_", " ")}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                        )}
                        {!workflow && (
                            <ReviewReports
                                key={section + params}
                                report={report.data}
                                section={section}
                                identity={identity}
                                filters={filters}
                            />
                        )}
                        {(workflow || section === "targets") && (
                            <ReviewWorkflows
                                key={section + params}
                                section={section}
                                body={report.data}
                                filters={filters}
                                can={can}
                                refresh={refresh}
                                pageSize={pageSize}
                                onPageChange={setPage}
                                onPageSizeChange={size => { setPageSize(size); setPage(1); }}
                                identity={identity}
                            />
                        )}
                    </>
                )}
            </main>
        </AppLayout>
    );
}
