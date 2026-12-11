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
                <div className="design-input flex max-w-sm items-center gap-2 focus-within:border-[var(--color-primary)]">
                    <Search className="size-4 shrink-0 text-[var(--color-muted)]" aria-hidden="true" />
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

            <div className="report-table" tabIndex={0} role="region" aria-label="Table rows" aria-busy={loading || updating}>
                <table className="w-full text-[13px]">
                    <thead>
                        {table.getHeaderGroups().map(hg => (
                            <tr key={hg.id}>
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
                                            'whitespace-nowrap px-3 py-2.5 text-left text-xs font-semibold',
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
                                <td colSpan={columns.length} className="py-10 text-center text-xs text-[var(--color-muted)]" role="status">
                                    Loading records…
                                </td>
                            </tr>
                        ) : rows.length === 0 ? (
                            <tr>
                                <td colSpan={columns.length} className="py-8 text-center text-xs text-[var(--color-muted)]">{emptyText}</td>
                            </tr>
                        ) : rows.map(row => (
                            <tr key={row.id}>
                                {row.getVisibleCells().map(cell => (
                                    <td
                                        key={cell.id}
                                        className={cn(
                                            'px-3 py-2.5 text-[var(--color-text)]',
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
