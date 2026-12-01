import React from "react";
import DataTable from "../ui/DataTable";
import { createColumnHelper } from "@tanstack/react-table";

const helper = createColumnHelper();
const columns = [
    helper.accessor("date", {
        header: "Admission Date",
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

export const DateWiseReplacementTable = ({ days = [] }) => (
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
