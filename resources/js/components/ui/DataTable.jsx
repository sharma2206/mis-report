import { useState } from 'react';
import {
    useReactTable, getCoreRowModel, getSortedRowModel, getFilteredRowModel,
    getPaginationRowModel, flexRender,
} from '@tanstack/react-table';
import { ChevronUp, ChevronDown, ChevronsUpDown, Search } from 'lucide-react';
import { TablePagination } from './TablePagination';
import { cn } from '../../utils/cn';

const SortIcon = ({ sorted }) => {
    if (!sorted) return <ChevronsUpDown className="w-3 h-3 text-slate-300" />;
    return sorted === 'asc'
        ? <ChevronUp   className="w-3 h-3 text-blue-500" />
        : <ChevronDown className="w-3 h-3 text-blue-500" />;
};

/**
 * Reusable TanStack Table component.
 *
 * Props:
 *  data       – array of row objects
 *  columns    – TanStack column defs (use createColumnHelper or plain objects)
 *  pageSize   – rows per page (default 15)
 *  searchable – show global search input (default true)
 *  className  – wrapper className
 *  emptyText  – message when no rows
 */
export default function DataTable({
    data = [],
    columns = [],
    pageSize = 15,
    searchable = true,
    className,
    emptyText = 'No data',
    loading = false,
    updating = false,
    initialSorting = [],
    server = null,
}) {
    const [globalFilter, setGlobalFilter] = useState('');
    const [sorting, setSorting] = useState(initialSorting);
    const [clientPagination, setPagination] = useState({ pageIndex: 0, pageSize });
    const pagination = server ? { pageIndex: server.page - 1, pageSize } : clientPagination;

    const table = useReactTable({
        data,
        columns,
        state: { globalFilter, sorting, pagination },
        onGlobalFilterChange: setGlobalFilter,
        onSortingChange: setSorting,
        onPaginationChange: setPagination,
        getCoreRowModel: getCoreRowModel(),
        getSortedRowModel: getSortedRowModel(),
        getFilteredRowModel: getFilteredRowModel(),
        getPaginationRowModel: server ? undefined : getPaginationRowModel(),
        manualPagination: !!server,
        manualSorting: !!server,
        pageCount: server?.pageCount,
        rowCount: server?.total,
        globalFilterFn: 'includesString',
    });

    const { rows } = table.getRowModel();
    const totalFiltered = server?.total ?? table.getFilteredRowModel().rows.length;
    const pageCount = table.getPageCount();
    const page = pagination.pageIndex + 1;
    const changePage = (target) => {
        if (server) server.onPageChange(target);
        else table.setPageIndex(target - 1);
    };

    return (
        <div className={cn('space-y-3', className)}>
            {searchable && (
                <div className="flex items-center gap-2 border border-slate-200 rounded-lg px-3 py-1.5 focus-within:border-blue-400 bg-white max-w-sm">
                    <Search className="w-3.5 h-3.5 text-slate-400 flex-shrink-0" />
                    <input
                        type="search"
                        aria-label="Search table"
                        value={globalFilter}
                        onChange={e => {
                            setGlobalFilter(e.target.value);
                            setPagination(current => ({ ...current, pageIndex: 0 }));
                        }}
                        placeholder="Search…"
                        className="min-w-0 flex-1 text-[13px] outline-none bg-transparent placeholder:text-slate-400"
                    />
                </div>
            )}

            <div className="overflow-x-auto rounded-lg border border-slate-200" tabIndex={0} role="region" aria-label="Table rows" aria-busy={loading || updating}>
                <table className="w-full text-[13px]">
                    <thead>
                        {table.getHeaderGroups().map(hg => (
                            <tr key={hg.id} className="border-b border-slate-200 bg-slate-100">
                                {hg.headers.map(header => (
                                    <th
                                        key={header.id}
                                        scope="col"
                                        colSpan={header.colSpan}
                                        aria-sort={
                                            header.column.getIsSorted() === 'asc'  ? 'ascending'  :
                                            header.column.getIsSorted() === 'desc' ? 'descending' :
                                            !server && header.column.getCanSort()  ? 'none'       : undefined
                                        }
                                        className={cn(
                                            'px-3 py-2.5 text-left text-xs font-semibold text-slate-700 whitespace-nowrap',
                                            header.column.columnDef.meta?.align === 'right' && 'text-right',
                                        )}
                                    >
                                        {!header.isPlaceholder && (!server && header.column.getCanSort() ? (
                                            <button type="button" onClick={header.column.getToggleSortingHandler()}
                                                className="inline-flex cursor-pointer items-center gap-1 rounded hover:text-blue-700 focus-visible:outline-2 focus-visible:outline-blue-600">
                                                {flexRender(header.column.columnDef.header, header.getContext())}
                                                <SortIcon sorted={header.column.getIsSorted()} />
                                            </button>
                                        ) : flexRender(header.column.columnDef.header, header.getContext()))}
                                    </th>
                                ))}
                            </tr>
                        ))}
                    </thead>
                    <tbody>
                        {loading ? (
                            <tr>
                                <td colSpan={columns.length} className="py-10 text-center text-[12px] text-slate-400" role="status">
                                    Loading records…
                                </td>
                            </tr>
                        ) : rows.length === 0 ? (
                            <tr>
                                <td colSpan={columns.length} className="py-8 text-center text-[12px] text-slate-400">{emptyText}</td>
                            </tr>
                        ) : rows.map(row => (
                            <tr key={row.id} className="border-b border-slate-100 last:border-b-0 even:bg-slate-50/70 hover:bg-blue-50/70">
                                {row.getVisibleCells().map(cell => (
                                    <td
                                        key={cell.id}
                                        className={cn(
                                            'px-3 py-2.5 text-slate-700',
                                            cell.column.columnDef.meta?.align === 'right' && 'text-right whitespace-nowrap tabular-nums',
                                            cell.column.columnDef.meta?.className,
                                        )}
                                    >
                                        {flexRender(cell.column.columnDef.cell, cell.getContext())}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {!loading && (
                <TablePagination
                    page={page}
                    pageCount={pageCount}
                    pageSize={pagination.pageSize}
                    total={totalFiltered}
                    rowCount={rows.length}
                    updating={updating}
                    onPageChange={changePage}
                    onPageSizeChange={server ? server.onPageSizeChange : size => setPagination({ pageIndex: 0, pageSize: size })}
                />
            )}
        </div>
    );
}
