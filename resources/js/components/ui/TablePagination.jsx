import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';

const PAGE_SIZES = [10, 20, 25, 50, 100];

export function PaginatedRows({ rows, children, defaultPageSize = 20 }) {
    const [pageSize, setPageSize] = useState(defaultPageSize);
    const [requestedPage, setPage] = useState(1);
    const pageCount = Math.max(1, Math.ceil(rows.length / pageSize));
    const page = Math.min(requestedPage, pageCount);
    const start = (page - 1) * pageSize;

    return (
        <>
            {children(rows.slice(start, start + pageSize), start)}
            <div className="p-3">
                <TablePagination
                    page={page}
                    pageCount={pageCount}
                    pageSize={pageSize}
                    total={rows.length}
                    onPageChange={setPage}
                    onPageSizeChange={size => { setPageSize(size); setPage(1); }}
                />
            </div>
        </>
    );
}

export function TablePagination({
    page, pageCount, pageSize, total = 0,
    rowCount = Math.max(0, Math.min(pageSize, total - (page - 1) * pageSize)),
    updating = false, onPageChange, onPageSizeChange,
}) {
    const firstRow = (page - 1) * pageSize + 1;
    const sizes = [...new Set([...PAGE_SIZES, pageSize])].sort((a, b) => a - b);

    return (
        <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-xs text-[var(--color-text-secondary)]">
            <span role="status">
                {updating ? 'Loading records…' : rowCount > 0
                    ? `Showing ${firstRow.toLocaleString()}–${(firstRow + rowCount - 1).toLocaleString()} of ${total.toLocaleString()}`
                    : '0 records'}
            </span>
            <div className="flex flex-wrap items-center gap-3">
                {onPageSizeChange && (
                    <label className="flex items-center gap-2 whitespace-nowrap">
                        Rows per page
                        <select
                            className="workspace-control"
                            value={pageSize}
                            disabled={updating}
                            onChange={event => onPageSizeChange(Number(event.target.value))}
                        >
                            {sizes.map(size => <option key={size} value={size}>{size}</option>)}
                        </select>
                    </label>
                )}
                {pageCount > 1 && (
                    <nav aria-label="Table pagination" className="flex items-center gap-1">
                        <PageButton label="Previous page" icon={ChevronLeft} onClick={() => onPageChange(page - 1)} disabled={updating || page <= 1} />
                        <span className="whitespace-nowrap px-2 font-medium tabular-nums">
                            Page {page} of {pageCount}
                        </span>
                        <PageButton label="Next page" icon={ChevronRight} onClick={() => onPageChange(page + 1)} disabled={updating || page >= pageCount} />
                    </nav>
                )}
            </div>
        </div>
    );
}

function PageButton({ label, icon: Icon, onClick, disabled }) {
    return (
        <button type="button" aria-label={label} title={label} onClick={onClick} disabled={disabled}
            className="workspace-control size-9">
            <Icon className="size-4" aria-hidden="true" />
        </button>
    );
}
