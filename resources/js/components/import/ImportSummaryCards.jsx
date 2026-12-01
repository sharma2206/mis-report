import {
    CheckCircle2,
    AlertTriangle,
    Clock3,
    Database,
    XCircle,
    Upload,
} from "lucide-react";
import { KpiCard } from "../ui/KpiCard";

export const ImportSummaryCards = ({
    logs = [],
    statuses = {},
    isLoading = false,
}) => {
    const activeLogs = Array.isArray(logs)
        ? logs.filter((log) => log.status !== "rolled_back")
        : [];
    const successful = activeLogs.filter(
        (log) => log.status === "success",
    ).length;
    const failed = activeLogs.filter((log) => log.status === "failed").length;
    const imported = activeLogs.reduce(
        (sum, log) => sum + Number(log.rows_imported || 0),
        0,
    );
    const rejected = activeLogs.reduce(
        (sum, log) => sum + Number(log.rows_errored || 0),
        0,
    );
    const pending = Object.values(statuses).filter(
        (status) =>
            status?.status === "pending" || status?.status === "processing",
    ).length;

    const cards = [
        {
            label: "Total Imports",
            value: activeLogs.length.toLocaleString("en-IN"),
            icon: Upload,
        },
        {
            label: "Successful Imports",
            value: successful.toLocaleString("en-IN"),
            icon: CheckCircle2,
        },
        {
            label: "Failed Imports",
            value: failed.toLocaleString("en-IN"),
            icon: XCircle,
        },
        {
            label: "Pending Validation",
            value: pending.toLocaleString("en-IN"),
            icon: Clock3,
        },
        {
            label: "Records Imported",
            value: imported.toLocaleString("en-IN"),
            icon: Database,
        },
        {
            label: "Rejected Records",
            value: rejected.toLocaleString("en-IN"),
            icon: AlertTriangle,
        },
    ];

    return (
        <section
            aria-label="Import summary"
            className="grid grid-cols-2 gap-3 xl:grid-cols-3 2xl:grid-cols-6"
        >
            {cards.map((card) => (
                <KpiCard
                    key={card.label}
                    {...card}
                    value={isLoading ? "—" : card.value}
                />
            ))}
        </section>
    );
};
