import { RefreshCw } from 'lucide-react';
import { useDispatch } from 'react-redux';
import { setGlobalRange } from '../../store/reportSlice';
import { cn } from '../../utils/cn';
import { DateRangeFilter } from './DateRangeFilter';
import { ReportBranchFilter } from './ReportGlobalFilters';

export function PageDateBar({
    from, to, onRange, onResetRange, onRefresh, isRefreshing = false, showBranch = true, children,
}) {
    const dispatch = useDispatch();
    const useDatesOnAllReports = () => {
        dispatch(setGlobalRange({ from, to }));
        onResetRange();
    };

    return (
        <section aria-label="Report filters" className="workspace-panel no-print flex flex-wrap items-end gap-3 p-3 sm:p-4">
            {showBranch && <ReportBranchFilter />}
            {children}
            <DateRangeFilter range={{ from, to }} onRange={onRange} />
            <div className="flex min-h-10 flex-wrap items-center gap-2 sm:ml-auto">
                {onResetRange && (
                    <>
                        <button type="button" className="workspace-control" onClick={onResetRange}>Use shared dates</button>
                        <button type="button" className="workspace-control" disabled={!from || !to} onClick={useDatesOnAllReports}>Set as shared dates</button>
                    </>
                )}
                {onRefresh && (
                    <button type="button" className="workspace-control" onClick={onRefresh} disabled={isRefreshing}>
                        <RefreshCw className={cn('size-3.5', isRefreshing && 'animate-spin')} aria-hidden="true" />
                        {isRefreshing ? 'Refreshing…' : 'Refresh'}
                    </button>
                )}
            </div>
        </section>
    );
}
