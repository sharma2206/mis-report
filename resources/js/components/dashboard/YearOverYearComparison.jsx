import { useState } from "react";
import { BarChart3 } from "lucide-react";
import { EmptyState } from "../ui/EmptyState";
import { Section } from "../ui/Section";
import { TableSkeleton } from "../ui/Skeleton";

const count = new Intl.NumberFormat("en-IN");
const currency = new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR" });
const metrics = [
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

export function YearOverYearComparison({ data, isLoading }) {
    const [metric, setMetric] = useState(metrics[0].key);
    const { label, money, billing } = metrics.find(({ key }) => key === metric);
    const format = (value) => value == null ? "—" : (money ? currency : count).format(value);
    const valueFor = (row) => billing && !row?.has_data ? null : row?.[metric] ?? null;
    const previousByMonth = new Map(data?.previous.map((row) => [row.month, row]));
    const hasData = data?.current.some((row) => valueFor(row) != null) ||
        data?.previous.some((row) => valueFor(row) != null);

    return (
        <Section title="Monthly year-over-year comparison" icon={BarChart3} action={
            <select aria-label="Comparison metric" className="workspace-control"
                value={metric} onChange={(event) => setMetric(event.target.value)}>
                {metrics.map(({ key, label }) => <option key={key} value={key}>{label}</option>)}
            </select>
        }>
            {isLoading ? <TableSkeleton rows={12} cols={5} /> : hasData ? (
                <>
                    <p className="mb-3 text-sm text-slate-600">
                        Compares calendar months for the year of the report end date.
                        The current calendar month may be incomplete. A dash means the value or change is unavailable.
                    </p>
                    <div className="overflow-x-auto rounded-lg border border-slate-200"
                        tabIndex={0} role="region" aria-label="Year-over-year monthly values">
                        <table className="w-full whitespace-nowrap text-sm">
                            <thead className="bg-slate-100 text-slate-700">
                                <tr>
                                    <th scope="col" className="px-3 py-2 text-left">Month</th>
                                    {[data.year - 1, data.year, "Difference", "Change %"].map((label) => (
                                        <th key={label} scope="col" className="px-3 py-2 text-right">{label}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {data.current.map((row) => {
                                    const prior = previousByMonth.get(row.month);
                                    const previous = valueFor(prior);
                                    const current = valueFor(row);
                                    const difference = current == null || previous == null ? null : current - previous;
                                    const change = difference == null || previous === 0
                                        ? "—"
                                        : percent.format(difference / Math.abs(previous));
                                    return (
                                        <tr key={row.month} className="border-t border-slate-100 tabular-nums">
                                            <th scope="row" className="px-3 py-2 text-left font-medium">{row.label}</th>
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
            ) : <EmptyState title={`No data for ${label.toLowerCase()} in either year`} />}
        </Section>
    );
}
