import DataTable from "../ui/DataTable";
import { createColumnHelper } from "@tanstack/react-table";

const helper = createColumnHelper();
const columns = [
    helper.accessor("date", {
        header: "Report Date",
        cell: (info) => (
            <span className="font-600 text-[var(--color-text)]">
                {info.getValue()}
            </span>
        ),
    }),
    helper.accessor("incoming", {
        header: "Incoming Records",
        meta: { align: "right" },
    }),
    helper.accessor("existing", {
        header: "Existing Records",
        meta: { align: "right" },
    }),
    helper.accessor("new", { header: "New", meta: { align: "right" } }),
    helper.accessor("duplicates", {
        header: "Duplicate Candidates",
        meta: { align: "right" },
    }),
    helper.accessor("replace", {
        header: "Replacement",
        meta: { align: "right" },
        cell: (info) => (
            <span className="font-700 text-[var(--color-warning)]">
                {info.getValue()}
            </span>
        ),
    }),
];

const replacementColumns = columns.filter((column) => !["new", "duplicates"].includes(column.accessorKey));
const billColumns = columns.filter((column) => column.accessorKey !== "replace").map((column) =>
    column.accessorKey === "duplicates" ? { ...column, header: "To Skip" } : column,
);

export const DateWiseReplacementTable = ({ days = [], reportType }) => (
    <div className="rounded-[var(--radius-panel)] border border-[var(--color-border)] bg-[var(--color-surface)]">
        <DataTable
            data={days}
            columns={reportType === "bill_items" ? billColumns : ["surgery", "cashier"].includes(reportType) ? replacementColumns : columns}
            searchable={false}
            pageSize={20}
            emptyText="No affected dates in this preview."
        />
    </div>
);
