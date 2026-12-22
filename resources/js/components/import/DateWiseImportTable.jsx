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
    helper.accessor((row) => row.updated ?? 0, { id: "updated", header: "Updated", meta: { align: "right" } }),
    helper.accessor("duplicates", {
        header: "To Skip",
        meta: { align: "right" },
    }),
];

export const DateWiseImportTable = ({ days = [] }) => (
    <div className="rounded-[var(--radius-panel)] border border-[var(--color-border)] bg-[var(--color-surface)]">
        <DataTable
            data={days}
            columns={columns}
            searchable={false}
            pageSize={20}
            emptyText="No affected dates in this preview."
        />
    </div>
);
