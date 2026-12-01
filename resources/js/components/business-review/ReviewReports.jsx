import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import client from "../../services/api";
import DataTable from "../ui/DataTable";
import EChart from "../ui/EChart";
import { Card, CardHeader, CardTitle, CardContent } from "../ui/Card";
import { StatusBadge } from "../ui/StatusBadge";

export function label(key) {
    const names = {
        gross_revenue: "Total group revenue (gross)",
        growth: "Revenue growth",
        closing_outstanding: "Closing outstanding",
        mri_arpp: "MRI ARPP",
        mri_daily_average: "MRI units per operating day",
        billed_mri_units: "MRI billed units",
        arpob: "ARPOB",
        alos: "ALOS",
    };
    return (
        names[key] ||
        key
            .replaceAll("_", " ")
            .replace(/\b(ip|op|er|mri|tds|ar|ohc)\b/gi, (s) => s.toUpperCase())
            .replace(/^./, (s) => s.toUpperCase())
    );
}

export function formatted(key, value) {
    if (value == null) return "Pending source verification";
    if (typeof value !== "number") return String(value);
    const amount =
        /revenue|sales|outstanding|collections|_target$|variance|arpob|mri_arpp|write_off|credit_notes|adjustments|^tds$/.test(
            key,
        );
    const pct = /achievement|growth|occupancy|contribution/.test(key);
    return (
        (amount && !pct ? "₹" : "") +
        value.toLocaleString("en-IN", { maximumFractionDigits: 2 }) +
        (pct ? "%" : "")
    );
}

export function ReviewTable({
    rows,
    empty = "No records for this period.",
    onSelect,
}) {
    const keys = Object.keys(rows[0] || {}).filter(
        (k) => !["tenant_id", "created_at", "updated_at"].includes(k),
    );
    const columns = keys.map((k) => ({
        accessorKey: k,
        header: label(k),
        cell: ({ getValue }) => formatted(k, getValue()),
    }));
    if (onSelect)
        columns.unshift({
            id: "details",
            header: "Details",
            cell: ({ row }) => (
                <button
                    className="text-blue-700 underline"
                    onClick={() => onSelect(row.original)}
                >
                    Open
                </button>
            ),
        });
    return (
        <DataTable
            data={rows}
            columns={columns}
            emptyText={empty}
            pageSize={10}
        />
    );
}

function Trend({ title, rows, axis, metrics, select }) {
    const available = rows.some((r) => metrics.some((m) => r[m] != null));
    return (
        <Card>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
            </CardHeader>
            <CardContent>
                {available ? (
                    <EChart
                        height={210}
                        option={{
                            tooltip: { trigger: "axis" },
                            legend: { bottom: 0, type: "scroll" },
                            grid: {
                                containLabel: true,
                                left: 4,
                                right: 16,
                                bottom: 38,
                                top: 20,
                            },
                            xAxis: {
                                type: "category",
                                data: rows.map((r) => r[axis]),
                                axisLabel: {
                                    color: "var(--color-muted)",
                                    fontSize: 11,
                                },
                            },
                            yAxis: {
                                type: "value",
                                axisLabel: {
                                    color: "var(--color-muted)",
                                    fontSize: 11,
                                },
                            },
                            series: metrics.map((k) => ({
                                name: label(k),
                                type: "bar",
                                barMaxWidth: 28,
                                itemStyle: {
                                    borderRadius: [4, 4, 0, 0],
                                    color: "var(--color-primary)",
                                },
                                data: rows.map((r) => r[k] ?? null),
                            })),
                        }}
                        onEvents={{ click: (e) => select(rows[e.dataIndex]) }}
                    />
                ) : (
                    <p className="py-8 text-sm text-[var(--color-muted)]">
                        Pending source verification
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

export function ReviewReports({ report, section, filters, identity }) {
    const [detail, setDetail] = useState(null);
    const [metric, setMetric] = useState("");
    const [showEvidence, setShowEvidence] = useState(false),
        [evidencePage, setEvidencePage] = useState(1);
    const evidence = useQuery({
        queryKey: ["brm-evidence", identity, filters, evidencePage],
        enabled: showEvidence,
        queryFn: () =>
            client
                .get("/business-review/evidence", {
                    params: { ...filters, page: evidencePage },
                })
                .then((r) => r.data),
    });
    const metrics = Object.keys(report.metrics);
    const active = metrics.includes(metric) ? metric : metrics[0];
    const displayMetric = (k) =>
        section === "targets" &&
        ["variance", "prorata_target", "target"].includes(k)
            ? filters?.target_metric || "net_revenue"
            : k;
    const branches = report.groups.filter((r) => r.dimension === "branch");
    const categories = report.groups.filter(
        (r) => r.dimension === "revenue_category",
    );
    return (
        <div className="space-y-5">
            <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-4">
                {metrics.map((k) => (
                    <button
                        key={k}
                        onClick={() => setMetric(k)}
                        aria-pressed={active === k}
                        className={
                            "rounded-xl border p-4 text-left " +
                            (active === k
                                ? "border-[var(--color-primary)] bg-[var(--color-primary-light)]"
                                : "border-[var(--color-border)] bg-[var(--color-surface)]")
                        }
                    >
                        <div className="text-[11px] font-600 uppercase tracking-wide text-[var(--color-text-secondary)]">
                            {label(k)}
                        </div>
                        <div
                            className={
                                report.metrics[k] == null
                                    ? "mt-2 text-[13px] text-[var(--color-muted)]"
                                    : "mt-2 text-[var(--text-kpi)] font-700 text-[var(--color-text)]"
                            }
                        >
                            {report.metrics[k] == null && k.includes("target")
                                ? "Pending target configuration"
                                : formatted(
                                      displayMetric(k),
                                      report.metrics[k],
                                  )}
                        </div>
                    </button>
                ))}
            </div>
            <div className="grid gap-3 lg:grid-cols-2">
                <Trend
                    title={label(active) + " by month"}
                    rows={report.monthly}
                    axis="period"
                    metrics={[active]}
                    select={setDetail}
                />
                {section === "overview" && (
                    <>
                        <Trend
                            title="Actual and approved target"
                            rows={report.monthly}
                            axis="period"
                            metrics={["net_revenue", "revenue_target"]}
                            select={setDetail}
                        />
                        <Trend
                            title="Current and comparison period"
                            rows={report.monthly}
                            axis="period"
                            metrics={["net_revenue", "previous_net_revenue"]}
                            select={setDetail}
                        />
                        <Trend
                            title="Branch contribution"
                            rows={branches}
                            axis="name"
                            metrics={["net_revenue"]}
                            select={setDetail}
                        />
                        <Trend
                            title="Revenue category contribution"
                            rows={categories}
                            axis="name"
                            metrics={["net_revenue"]}
                            select={setDetail}
                        />
                    </>
                )}
            </div>
            {report.rankings && (
                <div className="grid gap-4 lg:grid-cols-2">
                    {["top", "bottom"].map((k) => (
                        <section key={k}>
                            <h3 className="my-2 font-semibold">
                                {label(k)} specialities by revenue
                            </h3>
                            <ReviewTable
                                rows={report.rankings[k].map((r) => ({
                                    name: r.name,
                                    net_revenue: r.net_revenue,
                                    contribution: r.contribution,
                                }))}
                                onSelect={setDetail}
                            />
                        </section>
                    ))}
                </div>
            )}
            {report.groups.length > 0 && (
                <section>
                    <h3 className="my-2 font-semibold">
                        Performance breakdown
                    </h3>
                    <ReviewTable rows={report.groups} onSelect={setDetail} />
                </section>
            )}
            <section>
                <h3 className="my-2 font-semibold">Monthly detail</h3>
                <ReviewTable rows={report.monthly} onSelect={setDetail} />
            </section>
            <details className="rounded-lg border bg-white p-3">
                <summary>Calculation inputs</summary>
                <ReviewTable
                    rows={Object.entries(report.inputs).map(([key, value]) => ({
                        metric: label(key),
                        value: formatted(key, value),
                    }))}
                />
            </details>
            <details
                className="rounded-lg border bg-white p-3"
                onToggle={(e) => setShowEvidence(e.currentTarget.open)}
            >
                <summary>Verified source entries</summary>
                {showEvidence &&
                    (evidence.isError ? (
                        <p role="alert">Source entries could not be loaded.</p>
                    ) : evidence.isPending ? (
                        <p role="status">Loading entries…</p>
                    ) : (
                        <>
                            <ReviewTable
                                rows={evidence.data.data}
                                empty="No verified entries for this scope."
                            />
                            {evidence.data.last_page > 1 && (
                                <div>
                                    <button
                                        disabled={evidencePage === 1}
                                        onClick={() =>
                                            setEvidencePage(evidencePage - 1)
                                        }
                                    >
                                        Previous batch entries
                                    </button>
                                    {" " +
                                        evidencePage +
                                        " / " +
                                        evidence.data.last_page +
                                        " "}
                                    <button
                                        disabled={
                                            evidencePage >=
                                            evidence.data.last_page
                                        }
                                        onClick={() =>
                                            setEvidencePage(evidencePage + 1)
                                        }
                                    >
                                        Next batch entries
                                    </button>
                                </div>
                            )}
                        </>
                    ))}
            </details>
            {detail && (
                <section
                    aria-label="Selected detail"
                    className="rounded-xl border bg-blue-50 p-4"
                >
                    <button
                        className="float-right"
                        onClick={() => setDetail(null)}
                    >
                        Close
                    </button>
                    <h3>Selected detail</h3>
                    <dl className="grid gap-2 sm:grid-cols-3">
                        {Object.entries(detail).map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-xs">{label(k)}</dt>
                                <dd>{formatted(k, v)}</dd>
                            </div>
                        ))}
                    </dl>
                </section>
            )}
        </div>
    );
}
