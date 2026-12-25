import { useState } from "react";
import { BarChart3 } from "lucide-react";
import { EmptyState } from "../ui/EmptyState";
import { Section } from "../ui/Section";
import { TableSkeleton } from "../ui/Skeleton";

const count = new Intl.NumberFormat("en-IN");
const latestYear = new Date().getFullYear();
const years = Array.from({ length: latestYear - 1998 }, (_, index) => latestYear - index);
const currency = new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR" });
const dashboardMetrics = [
    { key: "op_visits", label: "OP visits" },
    { key: "ip_admissions", label: "IP admissions" },
    { key: "ip_discharges", label: "IP discharges" },
    { key: "er_visits", label: "ER visits" },
    { key: "surgeries", label: "Surgeries" },
    { key: "collections", label: "Collections", money: true },
    { key: "collection_transactions", label: "Collection transactions" },
    { key: "revenue", label: "Net revenue", money: true, billing: true },
    { key: "patients", label: "Unique billed patients", billing: true },
];
const percent = new Intl.NumberFormat("en-IN", {
    style: "percent",
    maximumFractionDigits: 1,
    signDisplay: "exceptZero",
});

function valueFor(row, metric) {
    if (metric.billing && row?.has_data === false) return null;
    const value = row?.[metric.key];
    return value == null || value === "" || !Number.isFinite(Number(value)) ? null : Number(value);
}

export function YearOverYearComparison({ data, isLoading, year, previousYear, onYearsChange,
    metrics = dashboardMetrics, title = "Monthly year-over-year comparison", error, onRetry }) {
    const [selected, setSelected] = useState(null);
    const current = data?.current ?? [];
    const previous = data?.previous ?? [];
    const available = metrics.filter(metric =>
        current.some(row => valueFor(row, metric) != null) ||
        previous.some(row => valueFor(row, metric) != null)
    );
    const metric = available.find(item => item.key === selected) ?? available[0] ?? metrics[0];
    const { money } = metric;
    const format = (value) => value == null ? "—" : (money ? currency : count).format(value);
    const previousByMonth = new Map(previous.map(row => [Number(row.month), row]));
    const currentByMonth = new Map(current.map(row => [Number(row.month), row]));
    const months = [...new Set([...previousByMonth.keys(), ...currentByMonth.keys()])].sort((a, b) => a - b);

    return (
        <Section title={title} icon={BarChart3}>
            <div className="mb-4 flex flex-wrap items-end gap-3">
                <label className="grid gap-1 text-xs font-semibold text-slate-600">
                    Compare with
                    <select className="workspace-control" value={previousYear}
                        onChange={event => onYearsChange({ year, previousYear: Number(event.target.value) })}>
                        {years.filter(value => value < year)
                            .map(value => <option key={value}>{value}</option>)}
                    </select>
                </label>
                <label className="grid gap-1 text-xs font-semibold text-slate-600">
                    Report year
                    <select className="workspace-control" value={year}
                        onChange={event => onYearsChange({ year: Number(event.target.value) })}>
                        {years.filter(value => value > 1999)
                            .map(value => <option key={value}>{value}</option>)}
                    </select>
                </label>
                <label className="grid gap-1 text-xs font-semibold text-slate-600">
                    Metric
                    <select aria-label="Comparison metric" className="workspace-control"
                        value={metric.key} onChange={(event) => setSelected(event.target.value)}>
                        {metrics.map(item => (
                            <option key={item.key} value={item.key} disabled={!available.includes(item)}>
                                {item.label}{!available.includes(item) && " (no data)"}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            {error ? <EmptyState title="Comparison could not be loaded"
                action={<button type="button" className="workspace-control" onClick={onRetry}>Retry</button>} />
                : isLoading ? <TableSkeleton rows={12} cols={5} /> : available.length ? (
                <>
                    <p className="mb-3 text-sm text-slate-600">
                        Compares the same calendar months in {previousYear} and {year}.
                        The current calendar month may be incomplete. A dash means the value or change is unavailable.
                    </p>
                    <div className="overflow-x-auto rounded-lg border border-slate-200"
                        tabIndex={0} role="region" aria-label="Year-over-year monthly values">
                        <table className="w-full whitespace-nowrap text-sm">
                            <thead className="bg-slate-100 text-slate-700">
                                <tr>
                                    <th scope="col" className="px-3 py-2 text-left">Month</th>
                                    {[previousYear, year, "Difference", "Change %"].map((label) => (
                                        <th key={label} scope="col" className="px-3 py-2 text-right">{label}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {months.map(month => {
                                    const prior = previousByMonth.get(month);
                                    const row = currentByMonth.get(month);
                                    const previous = valueFor(prior, metric);
                                    const current = valueFor(row, metric);
                                    const difference = current == null || previous == null ? null : current - previous;
                                    const change = difference == null || previous === 0
                                        ? "—"
                                        : percent.format(difference / Math.abs(previous));
                                    return (
                                        <tr key={month} className="border-t border-slate-100 tabular-nums">
                                            <th scope="row" className="px-3 py-2 text-left font-medium">{row?.label ?? prior.label}</th>
                                            <td className="px-3 py-2 text-right">{format(previous)}</td>
                                            <td className="px-3 py-2 text-right">{format(current)}</td>
                                            <td className="px-3 py-2 text-right">{format(difference)}</td>
                                            <td className="px-3 py-2 text-right">{change}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </>
            ) : <EmptyState title="No comparison data for either year" />}
        </Section>
    );
}
